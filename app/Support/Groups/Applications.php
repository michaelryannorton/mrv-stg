<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Models\GroupApplicationEvent;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Safety\ContentHolds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A person with an account asking to join a group that takes requests. Every request is a row and everything that
 * happens to it is written to an event log that is never changed; what a person answered is never deleted, only hidden
 * once the request is closed or the membership ends.
 */
class Applications
{
    /** What asking can be told: the request is in, or it is not and no reason is given. */
    public const ASKED = 'asked';

    public const REFUSED = 'refused';

    public const NOTE_LENGTH = 500;

    /** What deciding on a request can come to: done, or left as it was because it no longer could be. */
    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const SKIPPED = 'skipped';

    /** The most a leader may write to the people they decline. */
    public const MESSAGE_LENGTH = 300;

    /**
     * Whether this person may send a request to this group now, as far as the group and the person's history in it
     * allow. A person who left may ask again; one who was removed or banned may not, and is not told why. A person
     * already in the group has nothing to ask.
     */
    public static function maysApply(CommunityGroup $group, User $user): bool
    {
        return $group->takesApplications()
            && $user->suspended_at === null
            && $group->membershipFor($user) === null
            && ! $group->memberships()->where('user_id', $user->id)->whereIn('status', ['banned', 'removed'])->exists();
    }

    /** The request this person has waiting, if any. */
    public static function pending(CommunityGroup $group, User $user): ?GroupApplication
    {
        return $group->applications()->where('user_id', $user->id)->where('status', GroupApplication::PENDING)->latest('id')->first();
    }

    /**
     * Their latest request, if it was declined, for what they are told on their own screen. A decline followed by a
     * later request that was approved, taken back or replaced is no longer what they are told about.
     */
    public static function lastDeclined(CommunityGroup $group, User $user): ?GroupApplication
    {
        $latest = $group->applications()->where('user_id', $user->id)->latest('id')->first();

        return $latest?->status === self::DECLINED ? $latest : null;
    }

    /** Whether the group has written rules for a person to read before asking. */
    public static function hasRules(CommunityGroup $group): bool
    {
        return trim((string) $group->rules) !== '';
    }

    /** The questions as the apply screen draws them. */
    public static function questions(CommunityGroup $group): array
    {
        return array_values($group->join_questions ?? []);
    }

    /**
     * What a request holds, as the form fills it in: the answer to each question by its id.
     *
     * @return array<string, string>
     */
    public static function answersById(GroupApplication $application): array
    {
        return array_column($application->answers ?? [], 'answer', 'id');
    }

    /** Writes down something that happened to a request. */
    public static function record(GroupApplication $application, string $kind, ?User $actor = null, bool $batch = false): void
    {
        GroupApplicationEvent::create([
            'group_application_id' => $application->id,
            'community_group_id' => $application->community_group_id,
            'user_id' => $application->user_id,
            'actor_user_id' => $actor?->id,
            'kind' => $kind,
            'batch' => $batch,
        ]);
    }

    /**
     * Sends a request. Done under a lock on the group, so a pause or a change of setting made at the same moment is
     * respected. A person who already has one waiting keeps it as it is.
     *
     * @param  array<string, mixed>  $given  the answers by question id
     * @return self::ASKED|self::REFUSED
     *
     * @throws ValidationException where a required question has no answer or an answer is not one offered
     */
    public static function submit(CommunityGroup $group, User $user, array $given, ?string $note, bool $agreedToRules): string
    {
        $answers = EventQuestions::answersTo(self::questions($group), $given, null);

        return DB::transaction(function () use ($group, $user, $answers, $note, $agreedToRules) {
            $locked = CommunityGroup::lockForUpdate()->findOrFail($group->id);
            if (self::pending($locked, $user) !== null) {
                return self::ASKED;
            }
            if (! self::maysApply($locked, $user)) {
                return self::REFUSED;
            }

            $application = $locked->applications()->create([
                'user_id' => $user->id,
                'status' => GroupApplication::PENDING,
                'note' => self::cleanNote($note),
                'answers' => $answers,
                'rules_agreed_at' => $agreedToRules && self::hasRules($locked) ? now() : null,
                'last_changed_at' => now(),
            ]);
            self::record($application, 'submitted', $user);
            // A request from a new account that holds contact details is held by the site: the leaders are told when a reviewer approves it.
            if (! ContentHolds::screenRow('request', $application, $user, $locked->id, self::textOf($application->note, $answers))) {
                GroupNotices::queueApplicationReceived($application);
            }

            return self::ASKED;
        });
    }

    /**
     * Changes a waiting request, until a leader decides. Logged as an edit only when something is different.
     *
     * @param  array<string, mixed>  $given
     */
    public static function revise(GroupApplication $application, User $user, array $given, ?string $note, bool $agreedToRules): bool
    {
        $group = $application->group;
        $answers = EventQuestions::answersTo(self::questions($group), $given, null);

        return DB::transaction(function () use ($application, $user, $answers, $note, $agreedToRules, $group) {
            $current = GroupApplication::lockForUpdate()->findOrFail($application->id);
            if (! $current->isPending()) {
                return false;
            }
            $note = self::cleanNote($note);
            $agreedAt = $agreedToRules && self::hasRules($group) ? ($current->rules_agreed_at ?? now()) : null;
            $changed = $current->answers !== $answers || $current->note !== $note || ($current->rules_agreed_at === null) !== ($agreedAt === null);
            if ($changed) {
                $wasHeld = $current->screened_at !== null;
                $current->update(['answers' => $answers, 'note' => $note, 'rules_agreed_at' => $agreedAt, 'last_changed_at' => now()]);
                self::record($current, 'edited', $user);
                $held = ContentHolds::screenRow('request', $current, $user, $group->id, self::textOf($note, $answers));
                // Changed to text that is not held: it reaches the leaders now, as it would have on the first day.
                if ($wasHeld && ! $held) {
                    GroupNotices::queueApplicationReceived($current);
                }
            }

            return true;
        });
    }

    /** How many requests wait for a decision in this group. */
    public static function waiting(CommunityGroup $group): int
    {
        return $group->applications()->where('status', GroupApplication::PENDING)->count();
    }

    /**
     * Makes the person a member, the way an invitation does, and keeps how they came in. A request is left as it is,
     * and counted as skipped, where the person can no longer be admitted: banned, removed, suspended, already in, or
     * the request already decided. A pause on new members does not stop leaders deciding on requests already sent.
     *
     * @return self::APPROVED|self::SKIPPED
     */
    public static function approve(GroupApplication $application, User $by, bool $batch = false): string
    {
        return DB::transaction(function () use ($application, $by, $batch) {
            $current = GroupApplication::lockForUpdate()->find($application->id);
            if ($current === null || ! $current->isPending()) {
                return self::SKIPPED;
            }
            $group = $current->group;
            $user = $current->user;
            if ($user === null || $user->suspended_at !== null || $group->membershipFor($user) !== null
                || $group->memberships()->where('user_id', $user->id)->whereIn('status', ['banned', 'removed'])->exists()) {
                return self::SKIPPED;
            }

            // Marked first, so that coming in does not close it as one that was overtaken.
            $current->update(['status' => 'approved', 'decided_by_user_id' => $by->id, 'decided_at' => now()]);
            $group->appoint($user, 'member')->update(['group_application_id' => $current->id]);
            if ($user->roles()->doesntExist()) {
                $user->assignRole('resident');
            }
            self::record($current, 'approved', $by, $batch);
            ModerationLog::record('application_approved', $group, $by, $user->id, $batch ? 'in bulk' : null);
            GroupNotices::queueApplicationDecided($current, 'application_approved');

            return self::APPROVED;
        });
    }

    /**
     * Does not approve a request. What the person answered is kept and hidden. The message, if any, goes to the person
     * as from the group's leaders and names no one.
     *
     * @return self::DECLINED|self::SKIPPED
     */
    public static function decline(GroupApplication $application, User $by, ?string $message = null, bool $batch = false): string
    {
        return DB::transaction(function () use ($application, $by, $message, $batch) {
            $current = GroupApplication::lockForUpdate()->find($application->id);
            if ($current === null || ! $current->isPending()) {
                return self::SKIPPED;
            }
            $message = trim((string) $message);
            $current->update([
                'status' => 'declined',
                'decline_message' => $message === '' ? null : mb_substr($message, 0, self::MESSAGE_LENGTH),
                'answers_hidden_at' => now(),
                'decided_by_user_id' => $by->id,
                'decided_at' => now(),
            ]);
            self::record($current, 'declined', $by, $batch);
            ModerationLog::record('application_declined', $current->group, $by, $current->user_id, $batch ? 'in bulk' : null);
            GroupNotices::queueApplicationDecided($current, 'application_declined');

            return self::DECLINED;
        });
    }

    /** The person takes a waiting request back. */
    public static function withdraw(GroupApplication $application, User $user): bool
    {
        return DB::transaction(function () use ($application, $user) {
            $current = GroupApplication::lockForUpdate()->findOrFail($application->id);
            if (! $current->isPending()) {
                return false;
            }
            $current->update(['status' => 'withdrawn', 'answers_hidden_at' => now()]);
            self::record($current, 'withdrawn', $user);

            return true;
        });
    }

    /** A person who came in another way no longer has a request waiting. */
    public static function supersede(CommunityGroup $group, User $user): void
    {
        $group->applications()->where('user_id', $user->id)->where('status', GroupApplication::PENDING)->get()->each(function (GroupApplication $application) {
            $application->update(['status' => 'superseded', 'answers_hidden_at' => now()]);
            self::record($application, 'superseded');
        });
    }

    /** When a membership ends, what the person answered stays on record and is hidden from everyone but an administrator. */
    public static function hideAnswers(CommunityGroup $group, int $userId): void
    {
        $group->applications()->where('user_id', $userId)->whereNull('answers_hidden_at')->update(['answers_hidden_at' => now()]);
    }

    /** What the site's contact check reads in a request: the note and every text answer. */
    private static function textOf(?string $note, ?array $answers): string
    {
        $parts = [(string) $note];
        $answers ??= [];
        array_walk_recursive($answers, function ($value) use (&$parts) {
            if (is_string($value)) {
                $parts[] = $value;
            }
        });

        return implode("\n", $parts);
    }

    private static function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : mb_substr($note, 0, self::NOTE_LENGTH);
    }
}
