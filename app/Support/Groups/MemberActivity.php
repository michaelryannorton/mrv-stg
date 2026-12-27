<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who in a group has taken part lately. A member is inactive when they have written no topic, reply or photo, answered
 * no event and been checked in to none for this many days, and joined longer ago than that. Nobody is told, removed or
 * otherwise treated differently for it: leaders see it, and it can be asked for.
 */
class MemberActivity
{
    public const DAYS = 90;

    /** @return array<int, CarbonInterface|null> the latest sign of taking part in this group, by user id */
    public static function lastSeen(CommunityGroup $group): array
    {
        $id = $group->id;
        // Through the model, so that the one rule on which events anyone may read is applied; the group's own events are all of them here.
        $events = $group->events()->pluck('id');
        $rows = DB::table('group_topics')->where('community_group_id', $id)->whereNotNull('author_id')->whereNull('screened_at')->groupBy('author_id')
            ->selectRaw('author_id as user_id, max(created_at) as at')
            ->unionAll(DB::table('group_replies')->join('group_topics', 'group_topics.id', '=', 'group_replies.group_topic_id')
                ->where('group_topics.community_group_id', $id)->whereNotNull('group_replies.author_id')->whereNull('group_replies.screened_at')->whereNull('group_topics.screened_at')->groupBy('group_replies.author_id')
                ->selectRaw('group_replies.author_id as user_id, max(group_replies.created_at) as at'))
            ->unionAll(DB::table('group_photos')->where('community_group_id', $id)->whereNotNull('author_id')->whereNull('screened_at')->groupBy('author_id')
                ->selectRaw('author_id as user_id, max(created_at) as at'))
            ->unionAll(DB::table('event_responses')->whereIn('event_id', $events)->groupBy('user_id')
                ->selectRaw('user_id as user_id, max(updated_at) as at'))
            ->unionAll(DB::table('event_checkins')->whereIn('event_id', $events)->groupBy('user_id')
                ->selectRaw('user_id as user_id, max(created_at) as at'))
            ->get();

        $latest = [];
        foreach ($rows as $row) {
            $at = Carbon::parse($row->at);
            if (! isset($latest[$row->user_id]) || $at->gt($latest[$row->user_id])) {
                $latest[$row->user_id] = $at;
            }
        }

        return $latest;
    }

    /** @return list<int> ids of the group's active members who have not taken part for DAYS days */
    public static function inactiveUserIds(CommunityGroup $group): array
    {
        $since = now()->subDays(self::DAYS);
        $seen = self::lastSeen($group);

        return $group->activeMemberships()->get(['user_id', 'joined_at'])
            ->filter(fn ($m) => ($m->joined_at === null || $m->joined_at->lt($since)) && (! isset($seen[$m->user_id]) || $seen[$m->user_id]->lt($since)))
            ->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
