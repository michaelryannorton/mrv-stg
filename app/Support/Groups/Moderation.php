<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;

/** What a group's leaders and moderators do to keep posting in order: held posts and pauses. */
class Moderation
{
    public const PAUSE_DAYS = [1, 7, 30];

    public const APPROVAL = ['off', 'new', 'all'];

    public const SLOW_MINUTES = [0, 1, 5, 15, 60];

    /** Days of earlier conversation a new member may read, with null (all of it) as the other choice. */
    public const HISTORY_DAYS = [0, 30, 90];

    /** No one, the owner alone, the owner and co-organizers, or all leaders. Only the owner changes this. */
    public const EVERYONE = ['off', 'owner', 'owners', 'leaders'];

    public const EVENT_TOPICS = ['members', 'hosts'];

    /** Puts a waiting post up, or, after an appeal, a removed one back. */
    public static function approve(CommunityGroup $group, GroupTopic|GroupReply|GroupPhoto $post, User $actor, string $action = 'post_approved'): void
    {
        if ($post instanceof GroupPhoto) {
            $post->update(['held_at' => null, 'held_reason' => null, 'removed_at' => null]);
            if ($action === 'post_approved') {
                ModerationLog::record($action, $group, $actor, $post->author_id, $post->caption, photoId: $post->id);
            }

            return;
        }
        $topic = $post instanceof GroupReply ? $post->topic : $post;
        $post->update(['held_at' => null, 'held_reason' => null, 'removed_at' => null]);
        $topic->update(['last_post_at' => now()]);
        if ($action === 'post_approved') {
            // A reply that waited is news to the others only now; whoever approved it has read it.
            if ($post instanceof GroupReply) {
                GroupNotices::queueReply($topic, $post->author_id, hasSeen: $actor->id);
            } else {
                GroupNotices::queueNewTopic($topic, hasSeen: $actor->id);
            }
            ModerationLog::record($action, $group, $actor, $post->author_id, $topic->title, null, $topic->id, $post instanceof GroupReply ? $post->id : null);
        }
    }

    /** A refused post keeps its mark of having waited, so it never counts as one the group accepted. */
    public static function refuse(CommunityGroup $group, GroupTopic|GroupReply|GroupPhoto $post, User $actor): void
    {
        if ($post instanceof GroupPhoto) {
            $post->update(['removed_at' => now()]);
            ModerationLog::record('post_refused', $group, $actor, $post->author_id, $post->caption, photoId: $post->id);

            return;
        }
        $topic = $post instanceof GroupReply ? $post->topic : $post;
        $post->update(['removed_at' => now()]);
        ModerationLog::record('post_refused', $group, $actor, $post->author_id, $topic->title, null, $topic->id, $post instanceof GroupReply ? $post->id : null);
    }

    /** Owners reach everyone, co-organizers moderators and members, moderators members. Nobody pauses themselves. */
    public static function mayPause(CommunityGroup $group, User $actor, GroupMembership $target): bool
    {
        if ($target->community_group_id !== $group->id || $target->status !== 'active' || $target->user_id === $actor->id) {
            return false;
        }
        $rules = GroupRules::for($group, $actor);

        return match (true) {
            $actor->hasRole('administrator') => true,
            $rules->role() === 'owner' => $target->role !== 'owner',
            $rules->role() === 'co_organizer' => in_array($target->role, ['moderator', 'member'], true),
            $rules->role() === 'moderator' => $target->role === 'member',
            default => false,
        };
    }

    /** Null lifts it. */
    public static function pause(CommunityGroup $group, User $actor, GroupMembership $target, ?int $days): void
    {
        $target->update(['posting_paused_until' => $days === null ? null : now()->addDays($days)]);
        ModerationLog::record($days === null ? 'posting_resumed' : 'posting_paused', $group, $actor, $target->user_id,
            $days === null ? null : ($days === 1 ? '1 day' : "{$days} days"));
    }

    /** Stop, or allow again, new members (joins) or members' posting (posting). */
    public static function pauseGroup(CommunityGroup $group, User $actor, string $what, bool $on): void
    {
        $column = "{$what}_paused_at";
        if (($group->{$column} !== null) === $on) {
            return;
        }
        $group->update([$column => $on ? now() : null]);
        // Pausing announcements also stops the email of those not yet sent, and cancels those put off to a later time; they stay in the leaders' queue, and nobody is told.
        if ($what === 'messages' && $on) {
            GroupMessage::waiting()->where('community_group_id', $group->id)->update(['cancelled_at' => now(), 'cancel_reason' => 'paused']);
            GroupNotice::whereIn('group_message_id', GroupMessage::where('community_group_id', $group->id)->select('id'))
                ->whereNull('outcome')->update(['outcome' => 'skipped', 'done_at' => now()]);
        }
        ModerationLog::record("group_{$what}_".($on ? 'paused' : 'resumed'), $group, $actor);
    }
}
