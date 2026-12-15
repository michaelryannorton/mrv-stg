<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\EventResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The coming events a person answered or is hosting, soonest first. Each is found the way that person's screens find
 * it: in their own groups under the invitation rules, and elsewhere only while the event is still public.
 */
class MyEvents
{
    /**
     * @param  bool  $elsewhere  also events answered in groups the person is not in
     * @return list<array{uuid: string, title: string, when: string, group: string, slug: string, mark: string}>
     */
    public static function next(User $user, int $limit = 5, bool $elsewhere = false): array
    {
        $groups = collect(Calendars::groupsFor($user));
        $found = collect();

        foreach ($groups as $group) {
            $found = $found->concat(EventInvites::visible($group->events(), $group, $user)
                ->with(['responses' => fn ($query) => $query->where('user_id', $user->id)])
                ->whereIn('events.status', ['scheduled', 'cancelled', 'postponed'])
                ->upcoming()
                ->where(fn (Builder $mine) => $mine
                    ->whereHas('responses', fn (Builder $any) => $any->where('user_id', $user->id)->whereIn('answer', GroupNotices::TOLD_OF_CHANGES))
                    ->orWhereIn('events.id', Calendars::hosting($user, 'event_id'))
                    ->orWhereIn('events.group_series_id', Calendars::hosting($user, 'group_series_id')))
                ->orderBy('start_at')->limit($limit)->get()
                ->map(fn (Event $event) => [$event, $group, $event->responses->first()?->answer]));
        }

        if ($elsewhere) {
            $found = $found->concat(Event::withoutGlobalScope(Event::PUBLIC_ONLY)
                ->with(['group', 'responses' => fn ($query) => $query->where('user_id', $user->id)])
                ->whereNotNull('community_group_id')->whereNotIn('community_group_id', $groups->pluck('id'))
                ->where('events.group_audience', 'public')
                ->upcoming()
                ->whereIn('id', EventResponse::where('user_id', $user->id)->whereIn('answer', GroupNotices::TOLD_OF_CHANGES)->select('event_id'))
                ->orderBy('start_at')->limit($limit)->get()
                ->filter(fn (Event $event) => PublicGroupEvent::find($event->group, $event->uuid) !== null)
                ->map(fn (Event $event) => [$event, $event->group, $event->responses->first()?->answer]));
        }

        return $found->sortBy(fn (array $row) => $row[0]->start_at->getTimestamp())->take($limit)
            ->map(fn (array $row) => [
                'uuid' => $row[0]->uuid,
                'title' => $row[0]->title,
                'when' => GroupEvents::when($row[0]),
                'group' => $row[1]->name,
                'slug' => $row[1]->slug,
                // A cancellation matters more than the answer; a postponed date already says so in `when`.
                'mark' => $row[0]->status === 'cancelled' ? 'cancelled' : ($row[2] ?? 'hosting'),
            ])->values()->all();
    }
}
