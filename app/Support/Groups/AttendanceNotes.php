<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventAttendanceMark;
use App\Models\EventAttendanceNote;
use App\Models\EventCheckin;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * After an event, one of the people who ran it is asked who came. What they answer is read by administrators only, to
 * see how engagement is going; no leader, host or member is shown it again. The question is switched on for the groups
 * of a person an administrator has given groups.note-attendance, who must be the group's owner.
 */
class AttendanceNotes
{
    /** The question is asked from the end of the event for this many days. */
    public const DAYS = 14;

    /** Is the question asked for this group's events? */
    public static function enabled(CommunityGroup $group): bool
    {
        $owner = GroupMembership::where('community_group_id', $group->id)->where('role', 'owner')->where('status', 'active')->first();

        return $owner !== null && (bool) $owner->user?->can(GroupRules::NOTE_ATTENDANCE);
    }

    /** Is this event one the question can still be asked about, whoever is asked? */
    public static function open(CommunityGroup $group, Event $event): bool
    {
        return $event->status === 'scheduled'
            && $event->lastMoment()->isPast()
            && $event->lastMoment()->gt(now()->subDays(self::DAYS))
            && self::enabled($group)
            && ! EventAttendanceNote::where('event_id', $event->id)->exists();
    }

    /**
     * What the person who runs the event is shown: the people who said Going, each with a tick to start from, or null
     * where nothing is asked of them. The first to send settles it for all.
     *
     * @return array<string, mixed>|null
     */
    public static function panel(CommunityGroup $group, Event $event, User $viewer): ?array
    {
        if (! GroupRules::for($group, $viewer)->managesEvent($event) || ! self::open($group, $event)) {
            return null;
        }
        if (in_array($event->uuid, session('attendance_not_now', []), true)) {
            return null;
        }
        $present = EventCheckin::where('event_id', $event->id)->pluck('user_id')->merge(CheckIns::onlineAttended($event))->flip();

        return [
            'people' => $event->responses()->with('user:id,name')->where('answer', 'going')->get()
                ->sortBy(fn ($row) => mb_strtolower($row->user->name))
                ->map(fn ($row) => ['id' => $row->user_id, 'name' => $row->user->name, 'came' => $present->has($row->user_id)])->values(),
            'until' => $event->lastMoment()->copy()->addDays(self::DAYS)->setTimezone(GroupEvents::ZONE)->isoFormat('LL'),
        ];
    }

    /** Hides the question from this person, for this session, until the window ends. Writes nothing. */
    public static function notNow(Event $event): void
    {
        session()->put('attendance_not_now', array_values(array_unique([...session('attendance_not_now', []), $event->uuid])));
    }

    /**
     * Records the answer, once. Only people who said Going are marked; anyone else in the list is ignored.
     *
     * @param  list<int>  $came
     * @return bool false where the event was already noted
     */
    public static function record(Event $event, User $by, array $came, ?int $others): bool
    {
        $going = $event->responses()->where('answer', 'going')->pluck('user_id');

        return DB::transaction(function () use ($event, $by, $came, $others, $going) {
            if (EventAttendanceNote::where('event_id', $event->id)->lockForUpdate()->exists()) {
                return false;
            }
            EventAttendanceNote::create(['event_id' => $event->id, 'noted_by' => $by->id, 'others_came' => $others]);
            foreach ($going as $userId) {
                EventAttendanceMark::create(['event_id' => $event->id, 'user_id' => $userId, 'came' => in_array($userId, $came, true)]);
            }

            return true;
        });
    }
}
