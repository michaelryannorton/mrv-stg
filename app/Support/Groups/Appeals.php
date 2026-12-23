<?php

namespace App\Support\Groups;

use App\Models\GroupAppeal;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AppealReceived;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Decisions about a person, the one appeal each allows, and who may settle it. */
class Appeals
{
    public const DECISIONS = ['topic_removed', 'reply_removed', 'photo_removed', 'post_refused', 'posting_paused', 'removed', 'banned', 'blocked'];

    /** How long after a decision it may be appealed. */
    public const DAYS = 30;

    /** How long a decision stays listed for the person. */
    private const LISTED_DAYS = 90;

    /** @return Collection<int, ModerationLog> decisions others took about this person, newest first */
    public static function decisionsAbout(User $user): Collection
    {
        return ModerationLog::where('target_user_id', $user->id)->whereIn('action', self::DECISIONS)
            ->whereNotNull('community_group_id')
            ->where(fn ($any) => $any->whereNull('actor_id')->orWhere('actor_id', '!=', $user->id))
            ->where('created_at', '>', now()->subDays(self::LISTED_DAYS))
            ->latest('id')->get();
    }

    public static function mayAppeal(ModerationLog $decision, User $user): bool
    {
        return $decision->target_user_id === $user->id
            && $decision->actor_id !== $user->id
            && $decision->community_group_id !== null
            && in_array($decision->action, self::DECISIONS, true)
            && $decision->created_at->gt(now()->subDays(self::DAYS))
            && self::inEffect($decision)
            && ! GroupAppeal::where('moderation_log_id', $decision->id)->exists();
    }

    /** Is what was decided still so? */
    private static function inEffect(ModerationLog $decision): bool
    {
        $membership = fn () => GroupMembership::where('community_group_id', $decision->community_group_id)
            ->where('user_id', $decision->target_user_id);

        return match ($decision->action) {
            'removed', 'banned' => $membership()->where('status', $decision->action)->exists(),
            'blocked' => $membership()->where('status', 'banned')->exists(),
            'posting_paused' => $membership()->where('posting_paused_until', '>', now())->exists(),
            default => ($post = self::post($decision))?->removed_at !== null && ! ($post instanceof GroupPhoto && $post->erased_at !== null),
        };
    }

    /** The post a decision was about, while it exists. */
    public static function post(ModerationLog $decision): GroupTopic|GroupReply|GroupPhoto|null
    {
        if ($decision->group_photo_id !== null && in_array($decision->action, ['photo_removed', 'post_refused'], true)) {
            return GroupPhoto::find($decision->group_photo_id);
        }

        return match ($decision->action) {
            // A reply's row can be gone while its topic stays: then the decision has no post left.
            'reply_removed' => $decision->group_reply_id === null ? null : GroupReply::with('topic')->find($decision->group_reply_id),
            'topic_removed' => $decision->group_topic_id === null ? null : GroupTopic::find($decision->group_topic_id),
            'post_refused' => $decision->group_reply_id !== null
                ? GroupReply::with('topic')->find($decision->group_reply_id)
                : ($decision->group_topic_id === null ? null : GroupTopic::find($decision->group_topic_id)),
            default => null,
        };
    }

    public static function file(ModerationLog $decision, User $user, string $body): GroupAppeal
    {
        $appeal = GroupAppeal::create([
            'community_group_id' => $decision->community_group_id,
            'user_id' => $user->id,
            'moderation_log_id' => $decision->id,
            'body' => $body,
        ]);

        // The appeal is stored either way.
        foreach (User::role('administrator')->whereNotNull('email')->get() as $administrator) {
            try {
                $administrator->notify(new AppealReceived($appeal->group->name));
            } catch (\Throwable $e) {
                Log::error("Appeal notice failed for user {$administrator->id}: {$e->getMessage()}");
            }
        }

        return $appeal;
    }

    /**
     * An administrator, or an owner or co-organizer who did not take the action. Only an administrator where an
     * administrator or the owner took it, or where it answered a report kept from the group's leaders.
     */
    public static function mayDecide(GroupAppeal $appeal, User $user): bool
    {
        $decision = $appeal->decision;
        if ($appeal->user_id === $user->id) {
            return false;
        }
        if ($user->hasRole('administrator')) {
            // With nobody else able to, the one who decided it looks again.
            return $decision->actor_id !== $user->id || ! self::someoneElseCan($appeal);
        }

        return $decision->actor_id !== $user->id
            && ! self::forAdministrators($appeal)
            && in_array($appeal->group->membershipFor($user)?->role, GroupMembership::LEADERS, true);
    }

    private static function forAdministrators(GroupAppeal $appeal): bool
    {
        $decision = $appeal->decision;
        $actor = $decision->actor_id === null ? null : User::find($decision->actor_id);

        return ($actor !== null && ($actor->hasRole('administrator') || $appeal->group->membershipFor($actor)?->role === 'owner'))
            || ($decision->report_id !== null && (bool) Report::whereKey($decision->report_id)->value('admin_only'));
    }

    private static function someoneElseCan(GroupAppeal $appeal): bool
    {
        $not = array_values(array_filter([$appeal->user_id, $appeal->decision->actor_id]));
        if (User::role('administrator')->whereNotIn('id', $not)->exists()) {
            return true;
        }

        return ! self::forAdministrators($appeal)
            && $appeal->group->activeMemberships()->whereIn('role', GroupMembership::LEADERS)->whereNotIn('user_id', $not)->exists();
    }

    /** @return Collection<int, GroupAppeal> the open appeals this person may settle, oldest first */
    public static function waitingFor(User $user): Collection
    {
        return GroupAppeal::with(['group', 'decision', 'user:id,name'])->where('status', 'open')->oldest('id')->get()
            ->filter(fn (GroupAppeal $appeal) => self::mayDecide($appeal, $user))->values();
    }

    public static function decide(GroupAppeal $appeal, User $actor, bool $overturn, ?string $note): void
    {
        DB::transaction(function () use ($appeal, $actor, $overturn, $note) {
            if ($overturn) {
                self::undo($appeal, $actor);
            }
            $appeal->update(['status' => $overturn ? 'overturned' : 'upheld', 'decided_by' => $actor->id, 'decided_at' => now(), 'note' => $note]);
            ModerationLog::record($overturn ? 'appeal_overturned' : 'appeal_upheld', $appeal->group, $actor, $appeal->user_id, $note);
        });
    }

    private static function undo(GroupAppeal $appeal, User $actor): void
    {
        $decision = $appeal->decision;
        $group = $appeal->group;
        $membership = $group->memberships()->where('user_id', $appeal->user_id)->first();

        if (in_array($decision->action, ['removed', 'banned'], true)) {
            // Back as a member; the answers to events that leaving took out are not put back.
            if ($membership !== null && $membership->status !== 'active') {
                $group->appoint($appeal->user, 'member');
            }
        } elseif ($decision->action === 'blocked') {
            // The block is lifted; the person was never a member and is not made one.
            if ($membership?->status === 'banned') {
                $membership->update(['status' => 'removed']);
            }
        } elseif ($decision->action === 'posting_paused') {
            $membership?->update(['posting_paused_until' => null]);
        } elseif (($post = self::post($decision)) !== null) {
            Moderation::approve($group, $post, $actor, 'appeal_overturned');
        }
    }
}
