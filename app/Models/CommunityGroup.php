<?php

namespace App\Models;

use App\Support\Groups\Applications;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventInvites;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupNotices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A group inside the Community section. */
class CommunityGroup extends Model
{
    /** Who outside a group sees it: nobody, its name and city, or its page and public events. */
    public const VISIBILITIES = ['hidden', 'listed', 'public'];

    /**
     * How a person comes in: only with an invitation, by joining on their own, or by asking and being approved. Open is
     * for a Public group only; asking is for a Public or a Listed one.
     */
    public const ADMISSIONS = ['invitation', 'open', 'approval'];

    /** The most questions a group may ask of a person who asks to join. */
    public const MOST_JOIN_QUESTIONS = 3;

    public const STATUSES = ['draft', 'active', 'archived'];

    /** Addresses under /groups that are, or will be, pages of their own. */
    public const RESERVED_SLUGS = ['join', 'new', 'create', 'settings', 'blocked', 'accept', 'help', 'attendance', 'calendar', 'decisions', 'appeals'];

    protected $fillable = [
        'closing_at', 'closing_note', 'closing_by', 'closing_reminded_at', 'name', 'slug', 'summary', 'description', 'welcome_message', 'rules', 'city', 'links',
        'picture_key', 'picture_widths', 'status', 'show_member_list', 'source_url', 'created_by', 'moderators_can_remove', 'moderators_can_message', 'members_can_schedule', 'members_may_invite', 'bulk_invites', 'invite_followups', 'topic_tags', 'require_topic_tag', 'history_days', 'anonymous_posting', 'everyone_mention', 'everyone_mentioned_at', 'ownership_offered_to',
        'visibility', 'admission', 'join_questions', 'show_member_count', 'outsiders_can_answer', 'who_for', 'cost_note', 'experience_note', 'access_note', 'languages', 'post_approval', 'held_words', 'slow_mode_minutes', 'event_topics', 'joins_paused_at', 'posting_paused_at', 'messages_paused_at',
    ];

    protected $casts = ['join_questions' => 'array', 'closing_at' => 'datetime', 'closing_reminded_at' => 'datetime', 'links' => 'array', 'picture_widths' => 'array', 'show_member_list' => 'boolean', 'show_member_count' => 'boolean', 'outsiders_can_answer' => 'boolean', 'moderators_can_remove' => 'boolean', 'moderators_can_message' => 'boolean', 'members_can_schedule' => 'boolean', 'members_may_invite' => 'boolean', 'bulk_invites' => 'boolean', 'invite_followups' => 'boolean', 'require_topic_tag' => 'boolean', 'anonymous_posting' => 'boolean', 'history_days' => 'integer', 'everyone_mentioned_at' => 'datetime', 'slow_mode_minutes' => 'integer', 'joins_paused_at' => 'datetime', 'posting_paused_at' => 'datetime', 'messages_paused_at' => 'datetime'];

    protected $attributes = ['status' => 'draft', 'visibility' => 'public', 'admission' => 'invitation', 'show_member_count' => true, 'outsiders_can_answer' => true, 'show_member_list' => true, 'moderators_can_remove' => false, 'moderators_can_message' => false, 'members_can_schedule' => false, 'members_may_invite' => false, 'bulk_invites' => false, 'invite_followups' => false, 'require_topic_tag' => false, 'anonymous_posting' => false, 'everyone_mention' => 'off', 'post_approval' => 'off', 'slow_mode_minutes' => 0, 'event_topics' => 'members'];

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'community_group_categories');
    }

    /** All of the group's events, including the ones nothing public may see. */
    public function topicSchedules(): HasMany
    {
        return $this->hasMany(GroupTopicSchedule::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class)->withoutGlobalScope(Event::PUBLIC_ONLY);
    }

    /** The person who set the closing day. */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closing_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(GroupInvitation::class);
    }

    public function mayInvite(User $user): bool
    {
        return $user->hasRole('administrator') || in_array($this->membershipFor($user)?->role, GroupMembership::LEADERS, true);
    }

    /** May this person send an invitation to one email address? Leaders and administrators, and members where the group allows it. */
    public function maySendInvitations(User $user): bool
    {
        return $this->mayInvite($user)
            || ($this->members_may_invite && $this->status === 'active' && $this->membershipFor($user)?->role === 'member');
    }

    /** A person who stops leading can no longer let others in with what they already handed out. */
    private function revokeInvitationsFrom(int $userId): void
    {
        $this->invitations()->where('issued_by', $userId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function activeMemberships(): HasMany
    {
        return $this->memberships()->where('status', 'active');
    }

    public function eventSeries(): HasMany
    {
        return $this->hasMany(GroupEventSeries::class);
    }

    public function membershipFor(User $user): ?GroupMembership
    {
        return $this->activeMemberships()->where('user_id', $user->id)->first();
    }

    /**
     * Who may open the group. While membership is by invitation there is no directory: an administrator, the
     * group's leaders, and its members once it is active (or after it is archived).
     */
    public function visibleTo(User $user): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        $membership = $this->membershipFor($user);

        return $membership !== null
            && ($this->status !== 'draft' || in_array($membership->role, GroupMembership::LEADERS, true));
    }

    /** Can a person with an account join this group on their own now? Paused groups and any other state say no. */
    public function takesOpenJoins(): bool
    {
        return $this->admission === 'open' && $this->visibility === 'public' && $this->status === 'active' && $this->joins_paused_at === null;
    }

    /** Can a person with an account ask to join this group now? Paused groups and any other state say no. */
    public function takesApplications(): bool
    {
        return $this->admission === 'approval' && in_array($this->visibility, ['public', 'listed'], true) && $this->status === 'active' && $this->joins_paused_at === null;
    }

    public function applications(): HasMany
    {
        return $this->hasMany(GroupApplication::class);
    }

    public function showsMembersTo(User $user): bool
    {
        return $this->show_member_list
            || $user->hasRole('administrator')
            || in_array($this->membershipFor($user)?->role, GroupMembership::LEADERS, true);
    }

    /** Bans a person who is not a member: they cannot answer its events, send it questions or join. */
    public function block(User $user): void
    {
        $this->memberships()->updateOrCreate(['user_id' => $user->id], ['role' => 'member', 'status' => 'banned', 'ended_at' => now()]);
        EventResponses::withdraw($user->id, $this->id);
    }

    /** Gives a person a role. A group has one owner: the one before becomes a co-organizer. */
    public function appoint(User $user, string $role): GroupMembership
    {
        return DB::transaction(function () use ($user, $role) {
            if ($role === 'owner') {
                $this->memberships()->where('role', 'owner')->where('user_id', '!=', $user->id)->update(['role' => 'co_organizer']);
            }

            $membership = $this->memberships()->firstOrNew(['user_id' => $user->id]);
            $joining = ! $membership->exists || $membership->status !== 'active';
            if ($joining) {
                $membership->fill(['status' => 'active', 'joined_at' => now(), 'ended_at' => null]);
            }
            $membership->role = $role;
            $membership->save();

            // A request to join that was waiting is closed, whatever way the person came in.
            if ($joining) {
                Applications::supersede($this, $user);
            }

            // A new member is welcomed in the leaders' words. Leaders wrote them, so they are not sent to.
            if ($joining && $role === 'member') {
                GroupNotices::queueWelcome($this, $user);
            }

            // A new owner ends any offer that was waiting.
            if ($role === 'owner') {
                $this->update(['ownership_offered_to' => null]);
            }

            if (! in_array($role, GroupMembership::LEADERS, true) && ! $user->hasRole('administrator')) {
                $this->revokeInvitationsFrom($user->id);
            }

            return $membership;
        });
    }

    public function end(GroupMembership $membership, string $status): void
    {
        // An offer made by, or to, someone who is leaving no longer stands.
        if ($membership->role === 'owner' || $this->ownership_offered_to === $membership->user_id) {
            $this->update(['ownership_offered_to' => null]);
        }
        // What the person said about themselves here, and any title, leave with them.
        $membership->update(['status' => $status, 'ended_at' => now(), 'named_publicly' => null, 'nickname' => null, 'introduction' => null, 'member_tag' => null, 'title' => null]);
        $this->revokeInvitationsFrom($membership->user_id);
        // What the person answered when they asked to join is kept and hidden from everyone but an administrator.
        Applications::hideAnswers($this, $membership->user_id);
        EventResponses::withdraw($membership->user_id, $this->id);
        EventHosts::withdraw($membership->user_id, $this);
        EventInvites::withdraw($membership->user_id, $this);
    }
}
