<?php

namespace App\Support\Groups;

use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Support\Content\MarkdownTree;
use App\Support\ExternalUrl;
use App\Support\PublicEventCard;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one definition of what a person outside a group is told about it. A Public group gives its page and its
 * public events; a Listed one its name, description and city; a Hidden, draft or archived one nothing. Members'
 * names (only leaders who agreed are named), the rules, the welcome message and online links are never here.
 * Every field is named, so a column added to groups later is not sent by accident.
 */
class PublicGroup
{
    /** The groups a person outside them may be told about. */
    public static function listed(): Builder
    {
        return CommunityGroup::query()->where('status', 'active')->whereIn('visibility', ['public', 'listed']);
    }

    /**
     * The directory narrowed by what a visitor typed and a topic they chose. Only what the directory shows is
     * searched: the name, the summary and the town of any listed group, and the topics of a public one.
     */
    public static function search(Builder $groups, ?string $words, ?string $topic): Builder
    {
        $words = trim(preg_replace('/\s+/u', ' ', (string) $words));
        foreach (array_slice(array_filter(explode(' ', mb_substr($words, 0, 100))), 0, 5) as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $groups->where(fn (Builder $any) => $any->where('name', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('city', 'like', $like)
                ->orWhere(fn (Builder $public) => $public->where('visibility', 'public')->whereHas('categories', fn ($category) => $category->where('name', 'like', $like))));
        }
        if (filled($topic)) {
            $groups->where('visibility', 'public')->whereHas('categories', fn ($category) => $category->where('name', $topic));
        }

        return $groups;
    }

    /** The topics a visitor can narrow the directory by: those of the public groups listed. */
    public static function topics(): array
    {
        return Category::query()->whereHas('groups', fn ($groups) => $groups->where('status', 'active')->where('visibility', 'public'))
            ->orderBy('name')->pluck('name')->all();
    }

    /** The short address that goes in print and messages; it leads to the group's page. */
    public static function shortUrl(CommunityGroup $group): string
    {
        return url('/g/'.$group->slug);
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
            'shareUrl' => self::shortUrl($group),
            'name' => $group->name,
            'summary' => $group->summary,
            'description' => MarkdownTree::make((string) $group->description),
            'city' => $group->city,
            'categories' => $public ? $group->categories->pluck('name')->sort()->values()->all() : [],
            'picture' => $public ? GroupPictures::sources($group) : null,
            'links' => $public ? self::links($group) : [],
            'events' => $public ? self::events($group, past: false) : null,
            'pastEvents' => $public ? self::events($group, past: true) : null,
            'hosts' => $public ? PublicHosts::ofGroup($group) : [],
            'photos' => $public ? PublicPhotos::of($group) : [],
            'members' => $public && $group->show_member_count ? $group->activeMemberships()->count() : null,
            'about' => $public ? array_filter([
                'who_for' => $group->who_for,
                'cost' => $group->cost_note,
                'experience' => $group->experience_note,
                'access' => $group->access_note,
                'languages' => $group->languages,
            ], filled(...)) : [],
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
     * The group's public events, coming or past. The events' own public-only rule decides which those are, so
     * this page shows what /events shows and nothing more.
     */
    private static function events(CommunityGroup $group, bool $past): array
    {
        return Event::query()
            ->published()
            ->with(PublicEventCard::RELATIONS)
            ->where('events.community_group_id', $group->id)
            ->when($past, fn ($query) => $query->ended()->orderByDesc('start_at'), fn ($query) => $query->upcoming()->orderBy('start_at'))
            ->limit(10)
            ->get()
            ->map(PublicGroupEvent::line(...))
            ->all();
    }
}
