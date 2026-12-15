<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\GroupTopicRead;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What is new to a person in conversations: something another person wrote since they last opened it, or, in one they
 * have never opened, since they joined the group.
 */
class TopicReads
{
    public static function mark(GroupTopic $topic, User $user): void
    {
        GroupTopicRead::updateOrCreate(['user_id' => $user->id, 'group_topic_id' => $topic->id], ['read_at' => now()]);
    }

    public static function readAt(GroupTopic $topic, User $user): ?Carbon
    {
        return GroupTopicRead::where('user_id', $user->id)->where('group_topic_id', $topic->id)->first()?->read_at;
    }

    /**
     * Which of these topics of one group have something new for this person. The caller has already chosen topics the
     * person may see.
     *
     * @param  Collection<int, GroupTopic>  $topics
     * @return list<int>
     */
    public static function unread(CommunityGroup $group, Collection $topics, User $user): array
    {
        if ($topics->isEmpty()) {
            return [];
        }
        $ids = $topics->pluck('id');
        $read = GroupTopicRead::where('user_id', $user->id)->whereIn('group_topic_id', $ids)->get()->keyBy('group_topic_id');
        $joined = $group->membershipFor($user)?->joined_at;
        // When a reply was put up, which for one that waited for approval is later than when it was written.
        $others = Conversations::shown(GroupReply::whereIn('group_topic_id', $ids), Blocks::hiddenFrom($user), ReportedItems::of($user, 'reply'))
            ->where(fn ($any) => $any->whereNull('author_id')->orWhere('author_id', '!=', $user->id))
            ->get(['group_topic_id', 'updated_at'])->groupBy('group_topic_id')->map(fn (Collection $replies) => $replies->max('updated_at'));

        return $topics->filter(function (GroupTopic $topic) use ($read, $joined, $others, $user) {
            $opened = $read->get($topic->id)?->read_at;
            $since = $opened ?? $joined;
            if ($since === null || $topic->held_at !== null || $topic->last_post_at === null || ! $topic->last_post_at->gt($since)) {
                return false;
            }

            return ($opened === null && $topic->author_id !== $user->id) || ($others->get($topic->id)?->gt($since) ?? false);
        })->pluck('id')->values()->all();
    }

    /** How many of a group's own conversations (not those about one event) have something new for this person. */
    public static function count(CommunityGroup $group, User $user): int
    {
        $joined = $group->membershipFor($user)?->joined_at;

        return $joined === null ? 0 : count(self::unread($group,
            Conversations::topics($group, null, $user)->where('last_post_at', '>', $joined)->get(), $user));
    }
}
