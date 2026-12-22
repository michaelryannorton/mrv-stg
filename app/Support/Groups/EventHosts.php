<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * An event's hosts and check-in helpers. A host is asked and accepts; a helper is simply named. A row for a repeating
 * event's series covers every date of it, those not yet made included.
 */
class EventHosts
{
    /** The rows that cover this date. */
    public static function for(Event $event): Builder
    {
        return EventHost::query()->where(fn (Builder $query) => $query->where('event_id', $event->id)
            ->when($event->group_series_id, fn (Builder $any) => $any->orWhere('group_series_id', $event->group_series_id)));
    }

    /** Is this person (by id) an accepted host of the event or its series? */
    public static function isHost(Event $event, int $userId): bool
    {
        return self::for($event)->where('user_id', $userId)->where('role', 'host')->where('status', 'accepted')->exists();
    }

    public static function has(Event $event, User $user, string $role): bool
    {
        return self::for($event)->where('user_id', $user->id)->where('role', $role)->where('status', 'accepted')->exists();
    }

    /** May this person change every date of the series, not only one? */
    public static function hostsSeries(Event $event, User $user): bool
    {
        return $event->group_series_id !== null && EventHost::where('group_series_id', $event->group_series_id)
            ->where('user_id', $user->id)->where('role', 'host')->where('status', 'accepted')->exists();
    }

    public static function invitation(Event $event, User $user): ?EventHost
    {
        return self::for($event)->where('user_id', $user->id)->where('status', 'invited')->first();
    }

    public static function ask(Event $event, User $actor, User $member, string $role, bool $wholeSeries): EventHost
    {
        $covers = $wholeSeries && $event->group_series_id !== null
            ? ['group_series_id' => $event->group_series_id, 'event_id' => null]
            : ['event_id' => $event->id, 'group_series_id' => null];
        $row = EventHost::firstOrNew([...$covers, 'user_id' => $member->id]);
        // Nobody is asked to do what they chose for themselves, or are already doing.
        $status = $role === 'helper' || $member->id === $actor->id || ($row->role === 'host' && $row->status === 'accepted')
            ? 'accepted'
            : 'invited';
        $row->fill(['role' => $role, 'status' => $status, 'invited_by' => $actor->id])->save();

        if ($status === 'invited') {
            GroupNotices::queueInvitation($event, $member->id);
        }

        return $row;
    }

    /** Takes a person off the events of a group they have left. What they attended stays. */
    public static function withdraw(int $userId, CommunityGroup $group): void
    {
        EventHost::where('user_id', $userId)->where(fn (Builder $query) => $query
            ->whereIn('event_id', Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('community_group_id', $group->id)->select('id'))
            ->orWhereIn('group_series_id', $group->eventSeries()->select('id')))->delete();
    }
}
