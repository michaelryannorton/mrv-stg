<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Support\Content\MarkdownTree;
use Illuminate\Support\Str;

/** What a list of groups shows about each one. Load categories and count active memberships first. */
class GroupCard
{
    public static function for(CommunityGroup $group, ?string $role = null): array
    {
        return [
            'slug' => $group->slug,
            'name' => $group->name,
            'summary' => self::summary($group),
            'city' => $group->city,
            'categories' => $group->categories->pluck('name')->sort()->values()->all(),
            'members' => (int) $group->active_memberships_count,
            'picture' => GroupPictures::sources($group),
            'status' => $group->status,
            'role' => $role,
        ];
    }

    public static function summary(CommunityGroup $group): string
    {
        return $group->summary ?: Str::limit(Str::squish(self::plainText(MarkdownTree::make((string) $group->description))), 160);
    }

    /** The words of a description without its formatting. */
    private static function plainText(array $nodes): string
    {
        return collect($nodes)
            ->map(fn (array $node) => match (true) {
                $node['t'] === 'text' => $node['v'],
                $node['t'] === 'br' => ' ',
                isset($node['children']) => self::plainText($node['children']).(in_array($node['t'], ['p', 'li', 'h2', 'h3'], true) ? ' ' : ''),
                default => '',
            })
            ->implode('');
    }
}
