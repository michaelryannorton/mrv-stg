<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\Venue;
use App\Support\ExternalUrl;
use App\Support\PlainText;
use App\Support\PublicEventCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * The one definition of what a person outside a group is told about one of its public events. Never here: a
 * typed street address, the online link, the outside sign-up link, anyone's name except a host who agreed, and
 * anything about questions, waivers or conversations.
 */
class PublicGroupEvent
{
    /** A cancelled or postponed event keeps its page, so a link to it still says what happened. */
    private const STATUSES = ['scheduled', 'cancelled', 'postponed'];

    /**
     * The event, if it is public. `$preview` is for a member looking at what an outsider would see, so it does
     * not ask whether the group itself is public.
     */
    public static function find(CommunityGroup $group, string $uuid, bool $preview = false): ?Event
    {
        if (! $preview && ($group->status !== 'active' || $group->visibility === 'hidden')) {
            return null;
        }

        return self::query($group)->where('events.uuid', $uuid)->first();
    }

    /** The group's events that are public by their own settings, those cancelled or postponed included. */
    public static function query(CommunityGroup $group): Builder
    {
        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)
            ->with(PublicEventCard::RELATIONS)
            ->where('events.community_group_id', $group->id)
            ->where('events.group_audience', 'public')
            ->where('events.editorial_status', 'published')
            ->whereIn('events.status', self::STATUSES);
    }

    /**
     * What a list of events shows: named fields of the one public event card (App\Support\PublicEventCard),
     * through which events reach public pages.
     */
    public static function line(Event $event): array
    {
        return Arr::only(PublicEventCard::make($event), ['uuid', 'title', 'start_at', 'end_at', 'timezone', 'all_day', 'place', 'excerpt']);
    }

    /** The typed address, the online link and a venue kept back: for a person who answered going. */
    public static function forThoseGoing(Event $event): array
    {
        $venue = $event->settings?->venue_id ? Venue::find($event->settings->venue_id) : null;

        return [
            'address' => $event->address_override,
            'venueAddress' => $event->settings?->hide_location && $venue !== null && $venue->venue_type !== 'online'
                ? self::address($venue)
                : null,
            'joinUrl' => $event->status === 'scheduled' ? ExternalUrl::web($event->join_url) : null,
        ];
    }

    private static function address(Venue $venue): string
    {
        return implode(', ', array_filter(array_map(PlainText::line(...), [
            $venue->address_line_1, $venue->address_line_2, $venue->city, trim($venue->state.' '.$venue->postal_code),
        ])));
    }

    public static function page(Event $event): array
    {
        $settings = $event->settings;
        $venue = $settings?->venue_id && ! $settings->hide_location ? Venue::find($settings->venue_id) : null;
        $venue = $venue?->venue_type === 'online' ? null : $venue;

        return [
            ...Arr::only(PublicEventCard::make($event), ['uuid', 'title', 'start_at', 'end_at', 'timezone', 'all_day', 'place', 'excerpt', 'description']),
            'descriptionNodes' => GroupEvents::descriptionNodes($event, (string) (PublicEventCard::make($event)['description'] ?? '')),
            'cancelled' => $event->status === 'cancelled',
            'postponed' => $event->status === 'postponed',
            'over' => $event->lastMoment()->isPast(),
            'online' => filled($event->join_url),
            // A venue record's address is public already; one a leader typed is not sent.
            'venue' => $venue === null ? null : [
                'address' => self::address($venue),
                'website' => ExternalUrl::web($venue->website_url),
                'phone' => $venue->phone,
            ],
            'topics' => $event->categories()->orderBy('name')->pluck('name')->all(),
            'access' => EventDetails::accessOf($event),
            'ages' => $settings?->ages,
            'photos' => (bool) $settings?->photos,
            // A number, never who. A leader who keeps the guest list to leaders keeps its size too.
            'going' => ($settings?->guest_list ?? 'members') === 'leaders'
                ? null
                : $event->responses()->where('answer', 'going')->get()->sum(fn (EventResponse $r) => $r->places()),
            // Where the event also offers an online place, how many take part that way (the number above counts the room).
            'goingOnline' => ($settings?->guest_list ?? 'members') === 'leaders' || ! EventAdmissions::hybrid($event)
                ? null
                : $event->responses()->where('answer', 'going')->get()->sum(fn (EventResponse $r) => $r->onlinePlaces()),
            'picture' => EventPictures::sources($settings),
        ];
    }
}
