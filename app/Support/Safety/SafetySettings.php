<?php

namespace App\Support\Safety;

use App\Models\SafetyLog;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The safety limits and screening rules. The defaults are in config/safety.php; what an administrator saves (one row,
 * key `safety`, in site_settings) replaces them number by number. Every number has a smallest and a largest value, so a
 * mistaken edit cannot switch a limit off. Nothing here is shown to members.
 */
class SafetySettings
{
    public const KEY = 'safety';

    private const CACHE = 'safety.settings';

    public const TIERS = ['new', 'established', 'trusted'];

    public const KINDS = ['topic', 'reply', 'photo'];

    /** smallest and largest allowed value of each number in a tier's kind */
    public const LIMIT_BOUNDS = [
        'burst' => [1, 20],
        'refill_seconds' => [1, 3600],
        'per_hour' => [1, 500],
        'per_day' => [1, 3000],
    ];

    public const THRESHOLD_BOUNDS = [
        'established_days' => [0, 365], 'established_posts' => [0, 500],
        'trusted_days' => [0, 3650], 'trusted_posts' => [0, 5000], 'strike_days' => [1, 730],
    ];

    /** @return array<string, mixed> the whole configuration, defaults with saved values on top */
    public static function all(): array
    {
        return Cache::remember(self::CACHE, 60, function () {
            $defaults = config('safety');
            $saved = SiteSetting::where('key', self::KEY)->first()?->value ?? [];
            $merged = array_replace_recursive($defaults, Arr::except($saved, ['contact']));
            $contact = $saved['contact'] ?? [];
            // Lists are replaced as a whole; the numbers inside the section are replaced one by one.
            $merged['contact'] = array_replace($defaults['contact'], $contact);
            $merged['contact']['surfaces'] = array_replace($defaults['contact']['surfaces'], (array) ($contact['surfaces'] ?? []));
            $merged['contact']['language'] = array_replace($defaults['contact']['language'], (array) ($contact['language'] ?? []));

            return $merged;
        });
    }

    public static function get(string $path, mixed $default = null): mixed
    {
        return Arr::get(self::all(), $path, $default);
    }

    /** @return array{burst: int, refill_seconds: int, per_hour: int, per_day: int} */
    public static function limit(string $tier, string $kind): array
    {
        return self::all()['limits']['tiers'][$tier][$kind];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** What an administrator has saved, or an empty list. */
    public static function saved(): array
    {
        return SiteSetting::where('key', self::KEY)->first()?->value ?? [];
    }

    /**
     * Checks the limit numbers an administrator sent: every number a whole number inside its bounds.
     *
     * @param  array<string, mixed>  $input  limits.tiers, limits.thresholds, limits.longest_wait_seconds, join
     * @return array{0: array<string, mixed>, 1: array<string, string>} the cleaned values, and the problems by field
     */
    public static function checkLimits(array $input): array
    {
        $clean = [];
        $problems = [];
        foreach (self::TIERS as $tier) {
            foreach (self::KINDS as $kind) {
                foreach (self::LIMIT_BOUNDS as $name => [$min, $max]) {
                    $value = Arr::get($input, "tiers.$tier.$kind.$name");
                    $field = "tiers.$tier.$kind.$name";
                    if (! self::isWhole($value) || $value < $min || $value > $max) {
                        $problems[$field] = "Use a whole number from $min to $max.";
                    } else {
                        Arr::set($clean, $field, (int) $value);
                    }
                }
                // The hour's ceiling cannot be higher than the day's.
                $hour = Arr::get($clean, "tiers.$tier.$kind.per_hour");
                $day = Arr::get($clean, "tiers.$tier.$kind.per_day");
                if ($hour !== null && $day !== null && $hour > $day) {
                    $problems["tiers.$tier.$kind.per_hour"] = 'The most in an hour cannot be more than the most in a day.';
                }
            }
        }
        foreach (self::THRESHOLD_BOUNDS as $name => [$min, $max]) {
            $value = Arr::get($input, "thresholds.$name");
            if (! self::isWhole($value) || $value < $min || $value > $max) {
                $problems["thresholds.$name"] = "Use a whole number from $min to $max.";
            } else {
                Arr::set($clean, "thresholds.$name", (int) $value);
            }
        }
        foreach (['longest_wait_seconds' => [60, 3600], 'duplicate_minutes' => [1, 1440], 'duplicate_min_length' => [5, 500]] as $name => [$min, $max]) {
            $value = Arr::get($input, $name);
            if (! self::isWhole($value) || $value < $min || $value > $max) {
                $problems[$name] = "Use a whole number from $min to $max.";
            } else {
                $clean[$name] = (int) $value;
            }
        }
        // A higher tier cannot be stricter than the one below it.
        foreach (self::KINDS as $kind) {
            foreach ([['new', 'established'], ['established', 'trusted']] as [$lower, $higher]) {
                foreach (['burst', 'per_hour', 'per_day'] as $name) {
                    $a = Arr::get($clean, "tiers.$lower.$kind.$name");
                    $b = Arr::get($clean, "tiers.$higher.$kind.$name");
                    if ($a !== null && $b !== null && $b < $a) {
                        $problems["tiers.$higher.$kind.$name"] = 'A tier that has earned more trust cannot be allowed less than the tier below it.';
                    }
                }
            }
        }
        foreach (['join.per_address_hour' => [1, 1000], 'join.per_email_hour' => [1, 50]] as $field => [$min, $max]) {
            $value = Arr::get($input, $field);
            if (! self::isWhole($value) || $value < $min || $value > $max) {
                $problems[$field] = "Use a whole number from $min to $max.";
            } else {
                Arr::set($clean, $field, (int) $value);
            }
        }

        return [$clean, $problems];
    }

    /**
     * Saves the limits, writes the values before and after to the safety history, and returns the problems, if any.
     *
     * @return array<string, string> problems by field; empty when saved
     */
    public static function saveLimits(array $input, User $actor): array
    {
        [$clean, $problems] = self::checkLimits($input);
        if ($problems !== []) {
            return $problems;
        }
        self::write(['limits' => Arr::only($clean, ['tiers', 'thresholds', 'longest_wait_seconds', 'duplicate_minutes', 'duplicate_min_length']), 'join' => $clean['join']], $actor, 'limits');

        return [];
    }

    /**
     * Saves the contact-detail settings (window, hosts, patterns). The caller has checked them with ContactScreen::check.
     *
     * @param  array<string, mixed>  $contact
     */
    public static function saveContact(array $contact, User $actor): void
    {
        self::write(['contact' => $contact], $actor, 'contact');
    }

    /** Puts back the default values for one part. */
    public static function reset(string $part, User $actor): void
    {
        $saved = self::saved();
        $before = $saved;
        unset($saved[$part === 'limits' ? 'limits' : $part]);
        if ($part === 'limits') {
            unset($saved['join']);
        }
        DB::transaction(function () use ($saved, $before, $actor, $part) {
            SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $saved, 'updated_by' => $actor->id]);
            SafetyLog::record('setting_reset', $actor, null, null, $part, ['before' => $before, 'after' => $saved]);
        });
        self::forget();
    }

    /** Puts back the values a history entry recorded as they were before. */
    public static function restore(SafetyLog $entry, User $actor): void
    {
        $before = $entry->meta['before'] ?? null;
        abort_unless(is_array($before), 422);
        $current = self::saved();
        DB::transaction(function () use ($before, $current, $actor, $entry) {
            SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $before, 'updated_by' => $actor->id]);
            SafetyLog::record('setting_restored', $actor, null, null, $entry->note, ['before' => $current, 'after' => $before, 'entry' => $entry->id]);
        });
        self::forget();
    }

    private static function write(array $changes, User $actor, string $part): void
    {
        $before = self::saved();
        $after = array_replace($before, $changes);
        if (isset($changes['limits'])) {
            $after['limits'] = array_replace($before['limits'] ?? [], $changes['limits']);
        }
        DB::transaction(function () use ($after, $before, $actor, $part) {
            SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $after, 'updated_by' => $actor->id]);
            SafetyLog::record('setting_changed', $actor, null, null, $part, ['before' => $before, 'after' => $after]);
        });
        self::forget();
    }

    private static function isWhole(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && preg_match('/^\d{1,6}$/', $value) === 1);
    }
}
