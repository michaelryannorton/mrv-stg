<?php

namespace App\Support\Emails;

use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Groups\GroupNotices;
use Illuminate\Support\Facades\DB;

/**
 * The emails an administrator can switch off for the whole site: the few that help and that nobody depends on to get in,
 * to be safe, or to hear that their plans have changed. All are on until someone switches one off.
 */
class EmailSwitches
{
    private const KEY = 'email_switches';

    /** The key of the email in EmailCatalog => the kind of group notice it is sent for. */
    public const EMAILS = [
        'event-new' => 'new_event',
        'event-confirmed' => 'confirmed',
        'event-reminder' => 'reminder',
        'conversation-new-topic' => 'new_topic',
        'conversation-reply' => 'reply',
    ];

    /** What people miss while an email is off, said before it is switched off. */
    private const LOST = [
        'event-new' => 'Members are not told that an event was added. They see it only when they look at the group’s page or calendar.',
        'event-confirmed' => 'People who answer Going get no email about it. The event’s page still shows their answer. Someone whose request to come is approved by a leader is still told.',
        'event-reminder' => 'People are not reminded the day before, so more of them may forget.',
        'conversation-new-topic' => 'Leaders and hosts are not told that someone started a conversation, so a question may wait. It is still marked as unread on the site.',
        'conversation-reply' => 'People are not told that someone replied to them. The conversation is still marked as unread on the site.',
    ];

    /** @return list<string> the kinds of group notice that are not emailed at present */
    public static function off(): array
    {
        return array_values(array_intersect_key(self::EMAILS, self::saved()['off']));
    }

    public static function isOff(string $kind): bool
    {
        return in_array($kind, self::off(), true);
    }

    /**
     * What is waiting is dropped, both ways: news is not sent late in a batch because the email came back on.
     *
     * @return bool whether anything changed
     */
    public static function set(string $email, bool $on, User $by): bool
    {
        return DB::transaction(function () use ($email, $on, $by) {
            SiteSetting::firstOrCreate(['key' => self::KEY], ['value' => []]);
            $row = SiteSetting::where('key', self::KEY)->lockForUpdate()->firstOrFail();
            $value = [...['off' => [], 'history' => []], ...$row->value ?? []];
            if ($on === ! isset($value['off'][$email])) {
                return false;
            }
            $entry = ['by' => $by->id, 'at' => now()->toIso8601String()];
            if ($on) {
                unset($value['off'][$email]);
            } else {
                $value['off'][$email] = $entry;
            }
            $value['history'][] = ['email' => $email, 'on' => $on, ...$entry];
            $row->update(['value' => $value, 'updated_by' => $by->id]);
            GroupNotices::dropWaiting(self::EMAILS[$email]);

            return true;
        });
    }

    /** @return array{on: bool, lost: string, history: list<array{on: bool, by: string, at: string}>}|null null for an email that has no switch */
    public static function state(string $email): ?array
    {
        if (! isset(self::EMAILS[$email])) {
            return null;
        }
        $saved = self::saved();
        $changes = array_reverse(array_values(array_filter($saved['history'], fn (array $change) => $change['email'] === $email)));

        return ['on' => ! isset($saved['off'][$email]), 'lost' => self::LOST[$email], 'history' => self::described($changes)];
    }

    /** @return array<string, array{by: string, at: string}> the emails that are off, by key */
    public static function offNow(): array
    {
        $off = self::saved()['off'];

        return array_combine(array_keys($off), self::described(array_values($off)));
    }

    /** @param  list<array<string, mixed>>  $changes */
    private static function described(array $changes): array
    {
        $names = User::whereIn('id', array_column($changes, 'by'))->pluck('name', 'id');

        return array_map(fn (array $change) => [
            ...$change,
            'by' => $names[$change['by']] ?? 'a former administrator',
            'at' => now()->parse($change['at'])->setTimezone('America/Los_Angeles')->format('M j, Y, g:i A').' Pacific',
        ], $changes);
    }

    /** @return array{off: array<string, array<string, mixed>>, history: list<array<string, mixed>>} */
    private static function saved(): array
    {
        return [...['off' => [], 'history' => []], ...SiteSetting::where('key', self::KEY)->first()?->value ?? []];
    }
}
