<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMembership;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Topics and replies, in a group and about its events: who may read them, who may write, and who may take them down.
 * Every page and action that touches them asks here first.
 */
class Conversations
{
    /** May this person read the group's conversations, or those about one of its events? */
    public static function maySee(CommunityGroup $group, ?Event $event, User $user): bool
    {
        if (! MemberAccess::maySeeGroups($user) || ! $group->visibleTo($user)) {
            return false;
        }

        // A draft event has no conversation; an invitation-only one has it for those who may know of the event.
        return $event === null
            || ($event->community_group_id === $group->id && $event->status !== 'draft' && EventInvites::sees($group, $event, $user));
    }

    /** May this person write there? An archived group is read only. */
    public static function mayPost(CommunityGroup $group, ?Event $event, User $user): bool
    {
        return $group->status === 'active'
            && self::maySee($group, $event, $user)
            && ($user->hasRole('administrator') || $group->membershipFor($user) !== null);
    }

    /** Pin, close and remove other people's posts. */
    public static function moderates(CommunityGroup $group, User $user): bool
    {
        return GroupRules::for($group, $user)->handlesReports();
    }

    /** A person takes down their own. A moderator does not reach what an owner or co-organizer wrote. */
    public static function mayRemove(CommunityGroup $group, User $user, ?int $authorId): bool
    {
        if ($authorId === $user->id) {
            return true;
        }
        if (! self::moderates($group, $user)) {
            return false;
        }
        $rules = GroupRules::for($group, $user);

        return $rules->editsSettings() || $authorId === null
            || ! $group->activeMemberships()->where('user_id', $authorId)->whereIn('role', GroupMembership::LEADERS)->exists();
    }

    /**
     * The topics a person is shown: pinned first, then the latest written in. The caller has asked maySee().
     *
     * @return Builder<GroupTopic>
     */
    public static function topics(CommunityGroup $group, ?Event $event, User $viewer): Builder
    {
        $hidden = Blocks::hiddenFrom($viewer);

        return GroupTopic::query()->with('author:id,name')
            ->withCount(['replies' => fn ($replies) => self::shown($replies, $hidden)])
            ->where('community_group_id', $group->id)
            ->where('event_id', $event?->id)
            ->whereNull('removed_at')
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden))
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')
            ->orderByDesc('last_post_at')->orderByDesc('id');
    }

    /** Replies that are not removed and not from someone blocked either way. */
    public static function shown($replies, array $hidden)
    {
        return $replies->whereNull('removed_at')
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden));
    }

    /** One topic as a line in a list. */
    public static function card(GroupTopic $topic): array
    {
        return [
            'uuid' => $topic->uuid,
            'title' => $topic->title,
            'author' => $topic->author?->name,
            'last' => self::when($topic->last_post_at ?? $topic->created_at),
            'replies' => (int) $topic->replies_count,
            'pinned' => $topic->pinned_at !== null,
            'closed' => $topic->closed_at !== null,
        ];
    }

    public static function when($time): string
    {
        return $time->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('lll');
    }

    public static function start(CommunityGroup $group, ?Event $event, User $author, array $data): GroupTopic
    {
        return GroupTopic::create([
            'uuid' => (string) Str::uuid(),
            'community_group_id' => $group->id,
            'event_id' => $event?->id,
            'author_id' => $author->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'last_post_at' => now(),
        ]);
    }

    public static function reply(GroupTopic $topic, User $author, string $body): GroupReply
    {
        return DB::transaction(function () use ($topic, $author, $body) {
            $reply = $topic->replies()->create(['author_id' => $author->id, 'body' => $body]);
            $topic->update(['last_post_at' => now()]);

            return $reply;
        });
    }

    /** Removing keeps the row, so that a report and the moderation record still have something to point at. */
    public static function removeTopic(CommunityGroup $group, GroupTopic $topic, User $actor, ?int $reportId = null): void
    {
        $topic->update(['removed_at' => now()]);
        // Taking down one's own is not moderation, unless it was done in answer to a report.
        if ($reportId !== null || $topic->author_id !== $actor->id) {
            ModerationLog::record('topic_removed', $group, $actor, $topic->author_id, $topic->title, $reportId);
        }
    }

    public static function removeReply(CommunityGroup $group, GroupReply $reply, User $actor, ?int $reportId = null): void
    {
        $reply->update(['removed_at' => now()]);
        if ($reportId !== null || $reply->author_id !== $actor->id) {
            ModerationLog::record('reply_removed', $group, $actor, $reply->author_id, $reply->topic->title, $reportId);
        }
    }

    public static function mark(CommunityGroup $group, GroupTopic $topic, User $actor, string $what, bool $on): void
    {
        $column = $what === 'pinned' ? 'pinned_at' : 'closed_at';
        if (($topic->{$column} !== null) === $on) {
            return;
        }
        $topic->update([$column => $on ? now() : null]);
        $action = ['pinned' => ['topic_unpinned', 'topic_pinned'], 'closed' => ['topic_reopened', 'topic_closed']][$what][(int) $on];
        ModerationLog::record($action, $group, $actor, $topic->author_id, $topic->title);
    }

    /**
     * Before an account is deleted: its replies go, and a topic it started goes too unless someone else replied, in
     * which case the title stays and the text is cleared.
     */
    public static function forget(int $userId): void
    {
        GroupReply::where('author_id', $userId)->delete();
        foreach (GroupTopic::where('author_id', $userId)->withCount('replies')->get() as $topic) {
            $topic->replies_count > 0 ? $topic->update(['body' => null]) : $topic->delete();
        }
    }
}
