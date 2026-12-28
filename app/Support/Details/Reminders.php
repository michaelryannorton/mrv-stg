<?php

namespace App\Support\Details;

use App\Models\DetailReminder;
use App\Models\User;
use App\Notifications\ConfirmDetails;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/** Who is due a reminder, and sending it. */
class Reminders
{
    /**
     * Reminders due as of this date, oldest unanswered record first, not more than the limit, leaving out a person asked
     * about the same record within the repeat period.
     *
     * @return list<array{kind: DetailKind, record: Model, user: User}>
     */
    public static function due(string $today, ?int $limit = null, ?string $only = null): array
    {
        $since = self::repeatSince($today);
        $rows = [];

        foreach (Kinds::all() as $kind) {
            if ($only !== null && $kind->key() !== $only) {
                continue;
            }
            foreach ($kind->due($today) as ['record' => $record, 'user' => $user]) {
                $recent = DetailReminder::where('subject_type', $kind->key())->where('subject_id', $record->getKey())
                    ->where('user_id', $user->id)->where('sent_at', '>=', $since)->exists();
                if (! $recent) {
                    $rows[] = ['kind' => $kind, 'record' => $record, 'user' => $user];
                }
            }
        }

        return array_slice($rows, 0, $limit ?? (int) config('details.per_run'));
    }

    /** A reminder sent since this moment is recent: the same person is not asked again by itself. */
    private static function repeatSince(string $today): CarbonImmutable
    {
        return CarbonImmutable::parse($today)->subDays((int) config('details.repeat_days'))->startOfDay();
    }

    /** The newest reminder this person was sent about this record. */
    public static function last(DetailKind $kind, Model $record, User $user): ?DetailReminder
    {
        return DetailReminder::where('subject_type', $kind->key())->where('subject_id', $record->getKey())
            ->where('user_id', $user->id)->orderByDesc('sent_at')->orderByDesc('id')->first();
    }

    /** Was this reminder sent so lately that a person has to say they want to send another? */
    public static function isRecent(?DetailReminder $reminder, string $today): bool
    {
        return $reminder !== null && $reminder->sent_at->greaterThanOrEqualTo(self::repeatSince($today));
    }

    /** Sends one reminder and logs it. */
    public static function send(DetailKind $kind, Model $record, User $user): void
    {
        $user->notify(new ConfirmDetails($kind->key(), $kind->noun(), $kind->name($record), self::link($kind->key(), $record, $user)));
        DetailReminder::create([
            'subject_type' => $kind->key(), 'subject_id' => $record->getKey(), 'user_id' => $user->id, 'sent_at' => now(),
        ]);
    }

    /** The link in the email: signed, for this record and this person, good for a few days. */
    public static function link(string $kind, Model $record, User $user): string
    {
        return url(URL::temporarySignedRoute('details.open', now()->addDays((int) config('details.link_days')), [
            'kind' => $kind, 'subject' => $record->getKey(), 'user' => $user->id,
        ], absolute: false));
    }

    /** The person answered: marks the reminders still open for this record as answered. */
    public static function answered(string $kind, Model $record, User $user): void
    {
        DetailReminder::where('subject_type', $kind)->where('subject_id', $record->getKey())->where('user_id', $user->id)
            ->whereNull('confirmed_at')->update(['confirmed_at' => now()]);
    }
}
