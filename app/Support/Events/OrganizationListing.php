<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventEditLog;
use Illuminate\Support\Collection;

/**
 * What an organization manager's screens say about an event: whether visitors see it, whether it waits for review,
 * whether the manager withdrew it or an administrator did not accept it, and whether it disagrees with its feed.
 * Only events listed under the organization (organizer_id) are ever asked about.
 */
class OrganizationListing
{
    public const PAST_SHOWN = 20;

    /**
     * @param  Collection<int, Event>  $events
     * @return array<int, string> state by event id
     */
    public static function states(Collection $events): array
    {
        $rejected = $events->where('editorial_status', 'rejected')->pluck('id');
        $withdrawn = $rejected->isEmpty() ? [] : EventEditLog::whereIn('event_id', $rejected)
            ->whereIn('action', ['withdrew', 'put_back'])->orderBy('id')->get()
            ->groupBy('event_id')->filter(fn (Collection $log) => $log->last()->action === 'withdrew')->keys()->all();

        return $events->mapWithKeys(fn (Event $event) => [$event->id => match ($event->editorial_status) {
            'published' => 'public',
            'rejected' => in_array($event->id, $withdrawn, true) ? 'withdrawn' : 'not_accepted',
            default => 'waiting',
        }])->all();
    }

    /**
     * One organization's events: everything that has not ended, and the most recent that have.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(int $organizationId): array
    {
        $base = fn () => Event::ofOrganizations([$organizationId])->with(['venue:id,name,city', 'eventSources:id,event_id']);
        $events = $base()->upcoming()->orderBy('events.start_at')->get()
            ->concat($base()->ended()->orderByDesc('events.start_at')->limit(self::PAST_SHOWN)->get());
        $states = self::states($events);

        return $events->map(fn (Event $event) => [
            'id' => $event->id,
            'title' => $event->title,
            'start_at' => $event->start_at?->toIso8601String(),
            'timezone' => $event->timezone,
            'place' => $event->location_name_override ?: $event->venue?->name,
            'state' => $states[$event->id],
            'ended' => $event->start_at?->isPast() && ($event->end_at === null || $event->end_at->isPast()),
            'fed' => $event->eventSources->isNotEmpty(),
            'differs' => $event->hasStaleFields(),
        ])->values()->all();
    }

    /** @return array{upcoming: int, differs: int, waiting: int} for the dashboard */
    public static function counts(int $organizationId): array
    {
        $upcoming = Event::ofOrganizations([$organizationId])->upcoming()->get(['events.id', 'events.editorial_status', 'events.stale_fields']);

        return [
            'upcoming' => $upcoming->whereIn('editorial_status', ['published', 'pending_review', 'unreviewed'])->count(),
            'differs' => $upcoming->filter(fn (Event $event) => $event->hasStaleFields())->count(),
            'waiting' => $upcoming->whereIn('editorial_status', ['pending_review', 'unreviewed'])->count(),
        ];
    }
}
