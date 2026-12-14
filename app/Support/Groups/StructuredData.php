<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use Carbon\CarbonInterface;

/**
 * schema.org records for search engines. They say only what the public page shows: they are built from what that
 * page is sent, never from a model's own fields.
 */
class StructuredData
{
    /** @param  array<string, mixed>  $page  PublicGroupEvent::page */
    public static function event(CommunityGroup $group, array $page): array
    {
        $url = route('groups.events.show', [$group->slug, $page['uuid']]);
        $time = fn (CarbonInterface $at) => $page['all_day']
            ? $at->copy()->setTimezone($page['timezone'] ?: GroupEvents::ZONE)->toDateString()
            : $at->copy()->setTimezone($page['timezone'] ?: GroupEvents::ZONE)->toIso8601String();
        $place = $page['place'] ? array_filter([
            '@type' => 'Place', 'name' => $page['place'], 'address' => $page['venue']['address'] ?? null,
        ]) : null;
        // The online link is not public: the event's own page stands for it.
        $online = $page['online'] ? ['@type' => 'VirtualLocation', 'url' => $url] : null;
        $places = array_values(array_filter([$place, $online]));

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $page['title'],
            'url' => $url,
            'startDate' => $time($page['start_at']),
            'endDate' => $page['end_at'] ? $time($page['end_at']) : null,
            'eventStatus' => 'https://schema.org/'.($page['cancelled'] ? 'EventCancelled' : ($page['postponed'] ? 'EventPostponed' : 'EventScheduled')),
            'eventAttendanceMode' => 'https://schema.org/'.($online && $place ? 'MixedEventAttendanceMode' : ($online ? 'OnlineEventAttendanceMode' : 'OfflineEventAttendanceMode')),
            'location' => count($places) > 1 ? $places : ($places[0] ?? null),
            'description' => $page['excerpt'] ?? null,
            'image' => isset($page['picture']['src']) ? url($page['picture']['src']) : null,
            'organizer' => ['@type' => 'Organization', 'name' => $group->name, 'url' => route('groups.show', $group->slug)],
        ]);
    }

    /** @param  array<string, mixed>|null  $picture  SharePicture::of */
    public static function group(CommunityGroup $group, ?array $picture): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $group->name,
            'url' => route('groups.show', $group->slug),
            'description' => GroupCard::summary($group),
            'areaServed' => $group->city,
            'image' => $picture['url'] ?? null,
        ]);
    }
}
