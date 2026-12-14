<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Support\Content\MarkdownTree;
use App\Support\ExternalUrl;
use App\Support\PublicEventCard;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one definition of what a person outside a group is told about it. A Public group gives its page and its
 * public events; a Listed one its name, description and city; a Hidden, draft or archived one nothing. Members,
 * how many there are, the rules, the welcome message and online links are never here. Every field is named, so
 * a column added to groups later is not sent by accident.
 */
class PublicGroup
{
    /** The groups a person outside them may be told about. */
    public static function listed(): Builder
    {
        return CommunityGroup::query()->where('status', 'active')->whereIn('visibility', ['public', 'listed']);
    }

    public static function isListed(CommunityGroup $group): bool
    {
        return $group->status === 'active' && in_array($group->visibility, ['public', 'listed'], true);
    }

    /** What the directory shows. Load categories first. */
    public static function card(CommunityGroup $group): array
    {
        $public = $group->visibility === 'public';

        return [
            'slug' => $group->slug,
            'name' => $group->name,
            'summary' => GroupCard::summary($group),
            'city' => $group->city,
            'categories' => $public ? $group->categories->pluck('name')->sort()->values()->all() : [],
            'picture' => $public ? GroupPictures::sources($group) : null,
        ];
    }

    /** The group's page. `$as` is the visibility to show it under, so a leader can see it before choosing. */
    public static function page(CommunityGroup $group, string $as): array
    {
        $public = $as === 'public';

        return [
            'slug' => $group->slug,
            'name' => $group->name,
            'summary' => $group->summary,
            'description' => MarkdownTree::make((string) $group->description),
            'city' => $group->city,
            'categories' => $public ? $group->categories->pluck('name')->sort()->values()->all() : [],
            'picture' => $public ? GroupPictures::sources($group) : null,
            'links' => $public ? self::links($group) : [],
            'events' => $public ? self::events($group) : null,
        ];
    }

    /** @return list<array{label: string, url: string}> */
    private static function links(CommunityGroup $group): array
    {
        return collect($group->links)
            ->map(fn (array $link) => ['label' => $link['label'], 'url' => ExternalUrl::web($link['url'])])
            ->filter(fn (array $link) => $link['url'] !== null)
            ->values()
            ->all();
    }

    /**
     * The group's coming events that are public. The events' own public-only rule decides which those are, so
     * this page shows what /events shows and nothing more.
     */
    private static function events(CommunityGroup $group): array
    {
        return Event::query()
            ->published()
            ->upcoming()
            ->where('events.community_group_id', $group->id)
            ->with(PublicEventCard::RELATIONS)
            ->orderBy('start_at')
            ->limit(10)
            ->get()
            ->map(function (Event $event) {
                $card = PublicEventCard::make($event);

                return collect($card)->only(['id', 'title', 'start_at', 'end_at', 'timezone', 'all_day', 'place', 'excerpt'])->all();
            })
            ->all();
    }
}
