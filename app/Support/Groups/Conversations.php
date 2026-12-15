<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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

    /** May this person start a topic there? A group may leave an event's topics to its hosts and leaders. */
    public static function mayStart(CommunityGroup $group, ?Event $event, User $user): bool
    {
        return self::mayPost($group, $event, $user)
            && ($event === null || $group->event_topics !== 'hosts' || self::moderates($group, $user)
                || GroupRules::for($group, $user)->hostsEvent($event));
    }

    /** Why this person may not post here for now, or null. Leaders and moderators are not stopped. */
    public static function pausedNote(CommunityGroup $group, User $user): ?string
    {
        if (self::moderates($group, $user)) {
            return null;
        }
        if ($group->posting_paused_at !== null) {
            return __('groups.refused.group_posting_paused');
        }
        $until = $group->membershipFor($user)?->posting_paused_until;

        return $until !== null && $until->isFuture() ? __('groups.refused.posting_paused', ['date' => self::when($until)]) : null;
    }

    /** With slow mode on, how many minutes until this person may post again; null when they may now. */
    public static function slowWait(CommunityGroup $group, User $user): ?int
    {
        if ($group->slow_mode_minutes === 0 || self::moderates($group, $user)) {
            return null;
        }
        $last = self::postsBy($group, $user, fn ($posts) => $posts->max('created_at'))->filter()->max();
        if ($last === null) {
            return null;
        }
        $seconds = now()->diffInSeconds(Carbon::parse($last)->addMinutes($group->slow_mode_minutes), false);

        return $seconds > 0 ? (int) ceil($seconds / 60) : null;
    }

    /** Why a post has to wait for a leader (approval, word, links), or null when it goes straight up. */
    public static function holdReason(CommunityGroup $group, User $author, string $text): ?string
    {
        if (self::moderates($group, $author)) {
            return null;
        }
        foreach (preg_split('/\R/u', (string) $group->held_words) as $word) {
            $word = trim($word);
            if ($word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $text)) {
                return 'word';
            }
        }
        $new = self::postsBy($group, $author, fn ($posts) => (int) $posts->whereNull('held_at')->whereNull('removed_at')->exists())->sum() === 0;
        if ($new && preg_match_all('~(?:https?://|\bwww\.)~i', $text) > 2) {
            return 'links';
        }

        return $group->post_approval === 'all' || ($group->post_approval === 'new' && $new) ? 'approval' : null;
    }

    /** One answer from the person's topics in the group, and one from their replies there. */
    private static function postsBy(CommunityGroup $group, User $user, callable $ask): Collection
    {
        return collect([
            $ask(GroupTopic::where('community_group_id', $group->id)->where('author_id', $user->id)),
            $ask(GroupReply::where('author_id', $user->id)->whereHas('topic', fn ($topic) => $topic->where('community_group_id', $group->id))),
            $ask(GroupPhoto::where('community_group_id', $group->id)->where('author_id', $user->id)),
        ]);
    }

    /** How many posts, topics, replies and photos together, one person may write in how many seconds. */
    private const POSTS = [20, 600];

    /** Null when this person may post now, and counts the post; or else what to tell them. */
    public static function refusal(CommunityGroup $group, User $user): ?string
    {
        if ($paused = self::pausedNote($group, $user)) {
            return $paused;
        }
        if ($minutes = self::slowWait($group, $user)) {
            return __('groups.refused.slow_mode', ['minutes' => $minutes]);
        }
        $key = "group-post:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::POSTS[0])) {
            return __('groups.refused.posting_fast', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]);
        }
        RateLimiter::hit($key, self::POSTS[1]);

        return null;
    }

    /** A post that waits is for its author and the moderators only. */
    public static function maySeePost(CommunityGroup $group, User $viewer, GroupTopic|GroupReply $post): bool
    {
        // What the person reported is not shown to them again.
        if (ReportedItems::has($viewer, $post instanceof GroupTopic ? 'topic' : 'reply', $post->id)) {
            return false;
        }

        return $post->held_at === null || $post->author_id === $viewer->id || self::moderates($group, $viewer);
    }

    /**
     * The topics a person is shown: pinned first, then the latest written in. The caller has asked maySee().
     *
     * @return Builder<GroupTopic>
     */
    public static function topics(CommunityGroup $group, ?Event $event, User $viewer): Builder
    {
        $hidden = Blocks::hiddenFrom($viewer);
        $reportedReplies = ReportedItems::of($viewer, 'reply');

        $moderates = self::moderates($group, $viewer);

        return GroupTopic::query()->with('author:id,name')
            ->withCount(['replies' => fn ($replies) => self::shown($replies, $hidden, $reportedReplies)])
            ->where('community_group_id', $group->id)
            ->where('event_id', $event?->id)
            ->whereNull('removed_at')
            ->whereNotIn('id', ReportedItems::of($viewer, 'topic'))
            ->when(! $moderates, fn ($query) => $query->where(fn ($any) => $any->whereNull('held_at')->orWhere('author_id', $viewer->id)))
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden))
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')
            ->orderByDesc('last_post_at')->orderByDesc('id');
    }

    /**
     * Replies everyone in the conversation is shown: not removed, not waiting, not from someone blocked either way, and
     * not one this person reported.
     *
     * @param  list<int>  $reported  ids of replies the viewer reported
     */
    public static function shown($replies, array $hidden, array $reported = [])
    {
        return $replies->whereNull('removed_at')->whereNull('held_at')
            ->when($reported !== [], fn ($query) => $query->whereNotIn('id', $reported))
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden));
    }

    /** The same, with the waiting ones this person may also see. */
    public static function visible($replies, CommunityGroup $group, User $viewer, array $hidden)
    {
        return $replies->whereNull('removed_at')
            ->when(($reported = ReportedItems::of($viewer, 'reply')) !== [], fn ($query) => $query->whereNotIn('id', $reported))
            ->when(! self::moderates($group, $viewer), fn ($query) => $query->where(fn ($any) => $any->whereNull('held_at')->orWhere('author_id', $viewer->id)))
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden));
    }

    /**
     * Topics as lines in a list, each marked if it has something new for the viewer.
     *
     * @param  iterable<GroupTopic>  $topics
     */
    public static function cards(CommunityGroup $group, iterable $topics, User $viewer): Collection
    {
        $topics = collect($topics)->values();
        $unread = TopicReads::unread($group, $topics, $viewer);

        return $topics->map(fn (GroupTopic $topic) => self::card($topic, in_array($topic->id, $unread, true)));
    }

    /** One topic as a line in a list. */
    private static function card(GroupTopic $topic, bool $unread): array
    {
        return [
            'unread' => $unread,
            'uuid' => $topic->uuid,
            'title' => $topic->title,
            'author' => $topic->author?->name,
            'last' => self::when($topic->last_post_at ?? $topic->created_at),
            'replies' => (int) $topic->replies_count,
            'pinned' => $topic->pinned_at !== null,
            'closed' => $topic->closed_at !== null,
            'waiting' => $topic->held_at !== null,
            'poll' => $topic->poll_kind !== null,
        ];
    }

    public static function when($time): string
    {
        return $time->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('lll');
    }

    public static function start(CommunityGroup $group, ?Event $event, User $author, array $data): GroupTopic
    {
        $poll = $data['poll'] ?? null;
        // The choices of a poll are read by the word and link filters too.
        $choices = collect($poll['options'] ?? [])->pluck('label')->filter()->implode("\n");
        $reason = self::holdReason($group, $author, $data['title']."\n".$data['body']."\n".$choices);

        $topic = GroupTopic::create([
            'uuid' => (string) Str::uuid(),
            'community_group_id' => $group->id,
            'event_id' => $event?->id,
            'author_id' => $author->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'last_post_at' => now(),
            'held_at' => $reason === null ? null : now(),
            'held_reason' => $reason,
        ]);
        if ($poll !== null) {
            Polls::create($topic, $poll);
        }
        if ($reason === null) {
            GroupNotices::queueNewTopic($topic);
        }

        return $topic;
    }

    public static function reply(GroupTopic $topic, User $author, string $body): GroupReply
    {
        $reason = self::holdReason($topic->group, $author, $body);

        return DB::transaction(function () use ($topic, $author, $body, $reason) {
            $reply = $topic->replies()->create([
                'author_id' => $author->id, 'body' => $body,
                'held_at' => $reason === null ? null : now(), 'held_reason' => $reason,
            ]);
            // A reply that waits does not move the topic up.
            if ($reason === null) {
                $topic->update(['last_post_at' => now()]);
                GroupNotices::queueReply($topic, $author->id);
            }

            return $reply;
        });
    }

    /** Removing keeps the row, so that a report and the moderation record still have something to point at. */
    public static function removeTopic(CommunityGroup $group, GroupTopic $topic, User $actor, ?int $reportId = null): void
    {
        $topic->update(['removed_at' => now()]);
        // Taking down one's own is not moderation, unless it was done in answer to a report.
        if ($reportId !== null || $topic->author_id !== $actor->id) {
            ModerationLog::record('topic_removed', $group, $actor, $topic->author_id, $topic->title, $reportId, $topic->id);
        }
    }

    public static function removeReply(CommunityGroup $group, GroupReply $reply, User $actor, ?int $reportId = null): void
    {
        $reply->update(['removed_at' => now()]);
        if ($reportId !== null || $reply->author_id !== $actor->id) {
            ModerationLog::record('reply_removed', $group, $actor, $reply->author_id, $reply->topic->title, $reportId, $reply->group_topic_id, $reply->id);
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
        ModerationLog::record($action, $group, $actor, $topic->author_id, $topic->title, topicId: $topic->id);
    }

    /**
     * Before an account is deleted: its replies go, and a topic it started goes too unless someone else replied, in
     * which case the title stays and the text is cleared.
     */
    public static function forget(int $userId): void
    {
        GroupReply::where('author_id', $userId)->delete();
        foreach (GroupTopic::where('author_id', $userId)->withCount('replies')->get() as $topic) {
            if ($topic->replies_count === 0) {
                $topic->delete();

                continue;
            }
            // The choices were its author's words too.
            $topic->pollOptions()->delete();
            $topic->update(['body' => null, 'poll_kind' => null]);
        }
    }
}
