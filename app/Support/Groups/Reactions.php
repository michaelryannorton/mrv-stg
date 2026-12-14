<?php

namespace App\Support\Groups;

use App\Models\GroupReaction;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\User;
use Illuminate\Support\Collection;

/** A fixed set of reactions to a topic or a reply. Totals are shown; who reacted is never sent to a page. */
class Reactions
{
    public const KINDS = ['like', 'love', 'laugh', 'celebrate', 'thanks'];

    public static function set(GroupTopic|GroupReply $post, User $user, string $kind, bool $on): void
    {
        $column = $post instanceof GroupTopic ? 'group_topic_id' : 'group_reply_id';
        $key = [$column => $post->id, 'user_id' => $user->id, 'kind' => $kind];
        $on ? GroupReaction::firstOrCreate($key) : GroupReaction::where($key)->delete();
    }

    /**
     * For each post that has any: its reactions in the fixed order.
     *
     * @param  'group_topic_id'|'group_reply_id'  $column
     * @param  iterable<int, int>  $ids
     * @return Collection<int, list<array{kind: string, count: int, mine: bool}>>
     */
    public static function on(string $column, iterable $ids, User $viewer): Collection
    {
        return GroupReaction::whereIn($column, collect($ids))->get([$column, 'user_id', 'kind'])->groupBy($column)
            ->map(fn (Collection $rows) => collect(self::KINDS)
                ->map(fn (string $kind) => [
                    'kind' => $kind,
                    'count' => $rows->where('kind', $kind)->count(),
                    'mine' => $rows->where('kind', $kind)->contains('user_id', $viewer->id),
                ])
                ->filter(fn (array $reaction) => $reaction['count'] > 0)->values()->all());
    }
}
