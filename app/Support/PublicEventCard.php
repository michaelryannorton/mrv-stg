<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The one definition of what a public page may receive about an event. Every public page that
 * lists events (/events, the channel pages) builds its payload here from an explicit field list, so
 * a column added to the events table later is never sent to the browser by accident. Internal and
 * moderation columns (overridden_fields, stale_fields, editorial_status, access_scope,
 * verification_status, created_by_user_id) and the event's own coordinates and street address are
 * not sent; adding a field here is a public-disclosure decision. The place text, the description
 * (as plain text) and the eligibility note were added by Michael's decision of 2026-11-27. The same
 * day Michael approved a map and distances on /events, so that page, and no other, is also given the
 * venue's map point and whether the venue is the online one. On 2026-11-29 Michael added the venue's street
 * address, for the location of a calendar entry (calendar_location); the page itself does not print it. On
 * 2026-12-14 he decided that a public group event names its group and links to its pages.
 */
class PublicEventCard
{
    /** Relations the card reads, with only the columns it needs. */
    public const RELATIONS = [
        'venue:id,name,city,address_line_1,address_line_2,state,postal_code,latitude,longitude,venue_type',
        'organizer:id,name',
        'categories:id,name,slug',
        'tags:id,name,slug',
        'audiences:id,name,slug',
        'eventSources:id,event_id,source_id,is_primary',
        'eventSources.source:id,base_url,collector_type',
        'group:id,name,slug',
    ];

    /** Access scopes for which a visitor is told to check that they may attend. */
    private const ELIGIBILITY_SCOPES = ['mixed', 'public_with_eligibility'];

    /**
     * @param  bool|null  $isPick  null leaves the key out (pages that have no notion of picks).
     * @param  bool  $withPoint  true for /events only: adds the venue's map point and the online mark.
     */
    public static function make(Event $event, ?bool $isPick = null, bool $withPoint = false): array
    {
        $taxonomy = fn (Collection $items) => $items
            ->map(fn ($item) => ['id' => $item->id, 'name' => $item->name, 'slug' => $item->slug])
            ->values();

        $description = PlainText::clean($event->description);
        $summary = PlainText::clean($event->short_description);

        $card = [
            'id' => $event->id,
            'uuid' => $event->uuid,
            'title' => $event->title,
            'slug' => $event->slug,
            'start_at' => $event->start_at,
            'end_at' => $event->end_at,
            'timezone' => $event->timezone,
            'all_day' => $event->all_day,
            'is_free' => $event->is_free,
            'place' => self::place($event),
            'calendar_location' => self::calendarLocation($event),
            'excerpt' => PlainText::excerpt($summary ?? $description),
            'description' => $description,
            'check_eligibility' => in_array($event->access_scope, self::ELIGIBILITY_SCOPES, true),
            'link' => self::link($event),
            'venue' => $event->venue ? ['id' => $event->venue->id, 'name' => $event->venue->name, 'city' => $event->venue->city] : null,
            'organizer' => $event->organizer ? ['id' => $event->organizer->id, 'name' => $event->organizer->name] : null,
            'categories' => $taxonomy($event->categories),
            'tags' => $taxonomy($event->tags),
            'audiences' => $taxonomy($event->audiences),
        ];

        // Only a public event of an active group that is not hidden gets here (the Event model's rule), so
        // naming its group and linking to both pages discloses what the group's own page does.
        if ($event->community_group_id !== null && $event->group !== null) {
            $card['group'] = [
                'name' => $event->group->name,
                'url' => route('groups.show', $event->group->slug, false),
                'event_url' => route('groups.events.show', [$event->group->slug, $event->uuid], false),
            ];
        }

        if ($isPick !== null) {
            $card['is_pick'] = $isPick;
        }

        if ($withPoint) {
            $card['online'] = $event->venue?->venue_type === 'online';
            $card['point'] = self::point($event);
        }

        return $card;
    }

    /**
     * The cards of the events page, which has a map and distances.
     *
     * @param  iterable<Event>  $events
     */
    public static function forEventsPage(iterable $events): BaseCollection
    {
        return collect($events)->map(fn (Event $event) => self::make($event, null, true))->values();
    }

    /** @return array{0: float, 1: float}|null the venue's latitude and longitude; none for the online venue */
    private static function point(Event $event): ?array
    {
        $venue = $event->venue;

        if ($venue === null || $venue->venue_type === 'online' || $venue->latitude === null || $venue->longitude === null) {
            return null;
        }

        return [(float) $venue->latitude, (float) $venue->longitude];
    }

    /** The venue and its city, otherwise the feed's own location text. */
    public static function place(Event $event): ?string
    {
        if ($event->venue) {
            return $event->venue->name.($event->venue->city ? ', '.$event->venue->city : '');
        }

        return PlainText::line($event->location_name_override);
    }

    /**
     * Where a calendar entry says the event is: the venue's name and postal address, so a phone can give
     * directions. Without a street address, or online, it is the same as place().
     */
    public static function calendarLocation(Event $event): ?string
    {
        $venue = $event->venue;
        $street = PlainText::line($venue?->address_line_1);

        if ($venue === null || $venue->venue_type === 'online' || $street === null) {
            return self::place($event);
        }

        $name = PlainText::line($venue->name);
        // Some venues are named by their own address.
        $bare = fn (?string $text) => rtrim(mb_strtolower((string) $text), ' .');

        return implode(', ', array_filter([
            $bare($name) === $bare($street) ? null : $name,
            $street,
            PlainText::line($venue->address_line_2),
            PlainText::line($venue->city),
            PlainText::line(trim($venue->state.' '.$venue->postal_code)),
        ]));
    }

    /**
     * Where the card sends a visitor: the event's own address, otherwise the web page of the feed
     * it came from. Links inside a description are never used: they may be forms or attachments.
     *
     * @return array{url: string, kind: 'event'|'source'}|null
     */
    public static function link(Event $event): ?array
    {
        if ($event->details_url) {
            return ['url' => $event->details_url, 'kind' => 'event'];
        }

        $page = $event->eventSources
            ->sortBy([['is_primary', 'desc'], ['id', 'asc']])
            ->map(fn ($link) => $link->source?->isFeed() ? $link->source->webPage() : null)
            ->first(fn (?string $url) => $url !== null);

        return $page ? ['url' => $page, 'kind' => 'source'] : null;
    }
}
