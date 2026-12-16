<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMessage;
use App\Models\ModerationLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Closing a group with notice. The owner (or an administrator) names a closing day at least two weeks ahead. Members are
 * told at once, again a week before, and on the day the group is archived: it stays readable and nothing new is posted.
 * Keeping the group open before then withdraws the closing and says so.
 */
class GroupClosing
{
    public const MIN_DAYS = 14;

    public const MAX_DAYS = 180;

    /** The last moment of the day typed, Pacific time. */
    public static function endOfDay(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, GroupEvents::ZONE)->endOfDay();
    }

    public static function earliest(): CarbonImmutable
    {
        return CarbonImmutable::now(GroupEvents::ZONE)->addDays(self::MIN_DAYS)->startOfDay();
    }

    public static function latest(): CarbonImmutable
    {
        return CarbonImmutable::now(GroupEvents::ZONE)->addDays(self::MAX_DAYS)->endOfDay();
    }

    public static function mayClose(CommunityGroup $group, User $user): bool
    {
        return $group->status === 'active' && GroupRules::for($group, $user)->assignsRoles();
    }

    public static function dayText(CommunityGroup $group): ?string
    {
        return $group->closing_at?->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('dddd, MMMM D, YYYY');
    }

    public static function schedule(CommunityGroup $group, User $by, string $day, ?string $note): void
    {
        $at = self::endOfDay($day);
        DB::transaction(function () use ($group, $by, $at, $note) {
            $group->update(['closing_at' => $at, 'closing_note' => $note, 'closing_by' => $by->id, 'closing_reminded_at' => null]);
            ModerationLog::record('group_closing_set', $group, $by, null, $at->toDateString());
        });
        $day = self::dayText($group->refresh());
        self::tell($group, $by, __('groups.closing.subject_set', ['group' => $group->name, 'day' => $day]), trim(
            __('groups.closing.body_set', ['group' => $group->name, 'day' => $day])."\n\n".($note ?? ''),
        ));
    }

    public static function keepOpen(CommunityGroup $group, User $by): void
    {
        DB::transaction(function () use ($group, $by) {
            $group->update(['closing_at' => null, 'closing_note' => null, 'closing_by' => null, 'closing_reminded_at' => null]);
            ModerationLog::record('group_closing_cancelled', $group, $by);
        });
        self::tell($group, $by, __('groups.closing.subject_kept', ['group' => $group->name]), __('groups.closing.body_kept', ['group' => $group->name]));
    }

    /** A week's warning, then the closing. Run hourly; each step happens once. */
    public static function run(): void
    {
        foreach (CommunityGroup::where('status', 'active')->whereNotNull('closing_at')->with('closer')->get() as $group) {
            if ($group->closing_at->isPast()) {
                $group->update(['status' => 'archived']);
                ModerationLog::record('group_closed', $group, null, null, $group->closing_at->toDateString());
                if ($group->closer !== null) {
                    self::tell($group, $group->closer, __('groups.closing.subject_closed', ['group' => $group->name]), __('groups.closing.body_closed', ['group' => $group->name]));
                }
            } elseif ($group->closing_reminded_at === null && $group->closing_at->lte(now()->addDays(7)) && $group->closer !== null) {
                $group->update(['closing_reminded_at' => now()]);
                self::tell($group, $group->closer, __('groups.closing.subject_week', ['group' => $group->name]), __('groups.closing.body_week', ['group' => $group->name, 'day' => self::dayText($group)]));
            }
        }
    }

    /**
     * An announcement from the person who closed the group, to its members. It is not held to the limit on how often a
     * leader may announce, because the notice cannot wait; a pause on the group's messages still stops it.
     */
    private static function tell(CommunityGroup $group, User $author, string $subject, string $body): void
    {
        if ($group->messages_paused_at !== null) {
            return;
        }
        $message = GroupMessage::create([
            'community_group_id' => $group->id, 'event_id' => null, 'author_id' => $author->id,
            'subject' => $subject, 'body' => $body, 'send_at' => null, 'queued_at' => now(),
        ]);
        GroupNotices::queueMessage($message, GroupMessages::recipients($group, null, $author));
    }
}
