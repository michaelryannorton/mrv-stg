<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\EventInvite;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Invitations to a group's events, and who sees an event that is only for the people invited: them, the group's
 * leaders, and the event's hosts and helpers. To everyone else it does not exist.
 */
class EventInvites
{
    /** The rows that cover this date. */
    public static function for(Event $event): Builder
    {
        return EventInvite::query()->where(fn (Builder $query) => $query->where('event_id', $event->id)
            ->when($event->group_series_id, fn (Builder $any) => $any->orWhere('group_series_id', $event->group_series_id)));
    }

    /** May this person know that the event exists? */
    public static function sees(CommunityGroup $group, Event $event, User $user): bool
    {
        // What a person reported is not shown to them again, except to those who lead the group.
        if (ReportedItems::has($user, 'event', $event->id) && ! GroupRules::for($group, $user)->editsSettings()) {
            return false;
        }

        return ! $event->settings?->invite_only
            || GroupRules::for($group, $user)->editsSettings()
            || self::for($event)->where('user_id', $user->id)->exists()
            || EventHosts::for($event)->where('user_id', $user->id)->exists();
    }

    /**
     * The same, for a list of one group's events.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation
     *
     * @param  T  $events
     * @return T
     */
    public static function visible($events, CommunityGroup $group, User $user)
    {
        if (GroupRules::for($group, $user)->editsSettings()) {
            return $events;
        }
        $mine = fn (string $model, string $column) => $model::query()->where('user_id', $user->id)->whereNotNull($column)->select($column);
        $events = $events->whereNotIn('events.id', ReportedItems::of($user, 'event'));

        return $events->where(fn ($any) => $any
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('event_settings')
                ->whereColumn('event_settings.event_id', 'events.id')->where('event_settings.invite_only', true))
            ->orWhereIn('events.id', $mine(EventInvite::class, 'event_id'))
            ->orWhereIn('events.group_series_id', $mine(EventInvite::class, 'group_series_id'))
            ->orWhereIn('events.id', $mine(EventHost::class, 'event_id'))
            ->orWhereIn('events.group_series_id', $mine(EventHost::class, 'group_series_id')));
    }

    /**
     * @param  iterable<int>  $userIds  members of the group
     * @return int how many were not invited already
     */
    public static function add(Event $event, User $actor, iterable $userIds, bool $wholeSeries): int
    {
        $covers = $wholeSeries && $event->group_series_id !== null
            ? ['group_series_id' => $event->group_series_id, 'event_id' => null]
            : ['event_id' => $event->id, 'group_series_id' => null];
        $added = 0;
        foreach ($userIds as $userId) {
            if (self::for($event)->where('user_id', $userId)->exists() && ! $wholeSeries) {
                continue;
            }
            $row = EventInvite::firstOrCreate([...$covers, 'user_id' => $userId], ['invited_by' => $actor->id]);
            if ($row->wasRecentlyCreated) {
                GroupNotices::queueInvited($event, $userId);
                $added++;
            }
        }

        return $added;
    }

    /** Where an event is for those invited, taking someone's invitation back takes their answers with it. */
    public static function remove(Event $event, EventInvite $row): void
    {
        $row->delete();

        $dates = $row->group_series_id === null
            ? collect([$event])
            : Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $row->group_series_id)->where('start_at', '>', now())->get();
        foreach ($dates as $date) {
            if (! $date->settings?->invite_only || ! $date->start_at->isFuture() || self::for($date)->where('user_id', $row->user_id)->exists()) {
                continue;
            }
            $response = $date->responses()->where('user_id', $row->user_id)->first();
            if ($response !== null) {
                EventResponses::remove($date, $response);
            }
        }
    }

    /** An event that becomes invitation-only keeps the people who had answered it, without writing to them. */
    public static function keepAnswered(Event $event): void
    {
        foreach ($event->responses()->pluck('user_id') as $userId) {
            if (! self::for($event)->where('user_id', $userId)->exists()) {
                EventInvite::create(['event_id' => $event->id, 'user_id' => $userId]);
            }
        }
    }

    /** Takes a person off the invitations of a group they have left. */
    public static function withdraw(int $userId, CommunityGroup $group): void
    {
        EventInvite::where('user_id', $userId)->where(fn (Builder $query) => $query
            ->whereIn('event_id', Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('community_group_id', $group->id)->select('id'))
            ->orWhereIn('group_series_id', $group->eventSeries()->select('id')))->delete();
    }
}
