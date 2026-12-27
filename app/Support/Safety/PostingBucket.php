<?php

namespace App\Support\Safety;

use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * How fast one person may post. For each kind of post (topic, reply, photo) a person has a bucket that holds at most
 * `burst` tokens and gets one back every `refill_seconds`; a post spends one. The bucket never holds more than its
 * capacity, so being away does not build up an allowance. Separately, an hourly and a daily ceiling are counted from
 * the posts themselves, so emptying the cache cannot raise them. One set of buckets serves all of a person's groups.
 *
 * A refusal spends nothing. A person who keeps trying is asked to wait longer each time, up to a set longest wait.
 * The wait is the only thing a person is told.
 */
class PostingBucket
{
    /**
     * Null when this person may post now, and the post is counted; otherwise how many seconds to wait.
     *
     * @param  string  $kind  topic, reply or photo
     * @param  string|null  $text  what is being posted, to refuse the same words twice in a row
     */
    public static function attempt(User $user, string $kind, ?string $text = null): ?int
    {
        $tier = TrustTier::for($user);
        if ($tier === TrustTier::EXEMPT) {
            return null;
        }
        $limit = SafetySettings::limit($tier, $kind);

        // Someone who was just refused is not let in again until the wait is over; trying meanwhile adds nothing.
        $until = (int) Cache::get(self::key($user, "until:$kind"), 0);
        if ($until > now()->getTimestamp()) {
            return $until - now()->getTimestamp();
        }

        if (($wait = self::ceilingWait($user, $kind, $limit)) !== null) {
            return self::refuse($user, $kind, $wait);
        }
        if (($wait = self::duplicateWait($user, $text)) !== null) {
            return self::refuse($user, $kind, $wait);
        }

        try {
            $wait = Cache::lock(self::key($user, "lock:$kind"), 5)->block(3, fn () => self::spend($user, $kind, $limit));
        } catch (LockTimeoutException) {
            // The counter could not be reached; the ceilings counted from the posts still hold.
            return null;
        }
        if ($wait !== null) {
            // Someone who has used up the bucket waits at least one refill, so that asking again at once gains nothing.
            return self::refuse($user, $kind, max($wait, $limit['refill_seconds']));
        }
        self::rememberText($user, $text);

        return null;
    }

    /** Takes one token if there is one; otherwise the seconds until there will be. */
    private static function spend(User $user, string $kind, array $limit): ?int
    {
        $key = self::key($user, "bucket:$kind");
        $now = now()->getTimestamp();
        $state = Cache::get($key);
        $tokens = $state === null ? (float) $limit['burst'] : min((float) $limit['burst'], $state['tokens'] + ($now - $state['at']) / $limit['refill_seconds']);

        if ($tokens < 1) {
            Cache::put($key, ['tokens' => $tokens, 'at' => $now], now()->addDays(2));

            return max(1, (int) ceil((1 - $tokens) * $limit['refill_seconds']));
        }
        Cache::put($key, ['tokens' => $tokens - 1, 'at' => $now], now()->addDays(2));

        return null;
    }

    /** The seconds until the hourly and the daily ceilings, counted from the posts, allow another; null if they do. */
    private static function ceilingWait(User $user, string $kind, array $limit): ?int
    {
        $now = now()->getTimestamp();
        $times = self::times($user, $kind);
        $waits = [];
        foreach ([['per_hour', 3600], ['per_day', 86400]] as [$name, $window]) {
            $inside = $times->filter(fn (int $time) => $time > $now - $window)->values();
            if ($inside->count() >= $limit[$name]) {
                // Another is allowed when enough of the earlier ones have aged out of the window.
                $waits[] = max(1, $inside[$inside->count() - $limit[$name]] + $window - $now);
            }
        }

        return $waits === [] ? null : max($waits);
    }

    /** @return Collection<int, int> the times of this person's posts of this kind in the last day, oldest first */
    private static function times(User $user, string $kind)
    {
        $query = match ($kind) {
            'topic' => GroupTopic::withoutGlobalScopes(),
            'reply' => GroupReply::withoutGlobalScopes(),
            'photo' => GroupPhoto::query(),
        };

        return $query->where('author_id', $user->id)->where('created_at', '>=', now()->subDay())->orderBy('created_at')->pluck('created_at')
            ->map(fn ($time) => $time->getTimestamp())->values();
    }

    /** The same words twice within the window: how long until they would not be the same words twice. */
    private static function duplicateWait(User $user, ?string $text): ?int
    {
        $hash = self::hash($text);
        if ($hash === null) {
            return null;
        }
        $at = Cache::get(self::key($user, "text:$hash"));
        if ($at === null) {
            return null;
        }
        $window = (int) SafetySettings::get('limits.duplicate_minutes') * 60;
        $left = $at + $window - now()->getTimestamp();

        return $left > 0 ? min($left, (int) SafetySettings::get('limits.longest_wait_seconds')) : null;
    }

    private static function rememberText(User $user, ?string $text): void
    {
        if (($hash = self::hash($text)) !== null) {
            Cache::put(self::key($user, "text:$hash"), now()->getTimestamp(), now()->addMinutes((int) SafetySettings::get('limits.duplicate_minutes')));
        }
    }

    /** A short fingerprint of the words with capitals, spacing and punctuation ignored; null for a short text. */
    private static function hash(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $plain = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));

        return mb_strlen($plain) >= (int) SafetySettings::get('limits.duplicate_min_length') ? sha1($plain) : null;
    }

    /**
     * Asks for a wait that grows with the refusals in the last ten minutes, up to the longest wait. A wait that the hourly
     * or daily ceiling set is a fact about the hour or the day, so the longest wait does not shorten it.
     */
    private static function refuse(User $user, string $kind, int $base): int
    {
        $longest = (int) SafetySettings::get('limits.longest_wait_seconds');
        $count = self::key($user, 'refusals');
        Cache::add($count, 0, now()->addMinutes(10));
        $times = (int) Cache::increment($count);
        $wait = $base >= $longest ? $base : min($longest, $base * $times);
        Cache::put(self::key($user, "until:$kind"), now()->getTimestamp() + $wait, now()->addSeconds($wait));

        return $wait;
    }

    private static function key(User $user, string $name): string
    {
        return "safety:post:{$user->id}:$name";
    }
}
