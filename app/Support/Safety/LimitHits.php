<?php

namespace App\Support\Safety;

use App\Models\CommunityGroup;
use App\Models\PostingLimitHit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Keeps a note each time someone is first refused a post in a group for posting too often, and tells that group's leaders
 * who keeps reaching the limit. A person who keeps trying while they wait is noted once. The person is told nothing more
 * than the wait.
 */
class LimitHits
{
    /** Tries closer together than this many minutes are one refusal. */
    public const SAME_REFUSAL_MINUTES = 10;

    public static function note(User $user, CommunityGroup $group, string $kind): void
    {
        $recent = PostingLimitHit::where('user_id', $user->id)->where('community_group_id', $group->id)
            ->where('created_at', '>=', now()->subMinutes(self::SAME_REFUSAL_MINUTES))->exists();
        if (! $recent) {
            PostingLimitHit::create(['user_id' => $user->id, 'community_group_id' => $group->id, 'kind' => $kind]);
        }
    }

    /**
     * People who have been refused at least the set number of times in the set number of days in this group.
     *
     * @return Collection<int, array{id: int, name: string, hits: int, last: Carbon}>
     */
    public static function repeated(CommunityGroup $group): Collection
    {
        $days = (int) SafetySettings::get('flag.days', 7);
        $least = (int) SafetySettings::get('flag.hits', 3);
        $rows = PostingLimitHit::where('community_group_id', $group->id)->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('user_id, count(*) as hits, max(created_at) as last')->groupBy('user_id')->havingRaw('count(*) >= ?', [$least])->get();
        $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('name', 'id');

        return $rows->map(fn ($row) => [
            'id' => (int) $row->user_id, 'name' => $names[$row->user_id] ?? '', 'hits' => (int) $row->hits, 'last' => Carbon::parse($row->last),
        ])->sortByDesc('hits')->values();
    }
}
