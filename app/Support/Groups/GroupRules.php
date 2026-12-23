<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMembership;
use App\Models\User;

/**
 * Who may do what to whom inside a group (docs/community-groups/02-people-and-permissions.md). An administrator may
 * do all of it. The owner appoints and hands over; owner and co-organizers run the group; moderators remove members
 * only where the group allows it.
 */
class GroupRules
{
    private ?string $role;

    private bool $admin;

    public function __construct(private CommunityGroup $group, private User $actor)
    {
        $this->admin = $actor->hasRole('administrator');
        $this->role = $group->membershipFor($actor)?->role;
    }

    public static function for(CommunityGroup $group, User $actor): self
    {
        return new self($group, $actor);
    }

    public function role(): ?string
    {
        return $this->role;
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** See the member management screen. */
    public function managesMembers(): bool
    {
        return $this->admin || $this->isLeader() || ($this->role === 'moderator' && $this->group->moderators_can_remove);
    }

    /** The permission an administrator gives a leader so that they may change who outside the group can see it and who can join. */
    public const SET_ACCESS = 'groups.set-access';

    /**
     * Change who outside the group can see it, in either direction (Hidden, Listed, Public), and whether people join by
     * invitation or on their own. Organizers do not have this by default: an administrator, or a leader the
     * administrators gave the permission to.
     */
    public function setsAccess(): bool
    {
        return $this->admin || ($this->isLeader() && $this->actor->can(self::SET_ACCESS));
    }

    /** The permission an administrator gives a leader so that they may add or change the waiver of an event. */
    public const USE_WAIVERS = 'groups.use-waivers';

    /**
     * The permission an administrator gives a group's owner so that the people who run the group's events are asked, once
     * an event is over, who came. See AttendanceNotes.
     */
    public const NOTE_ATTENDANCE = 'groups.note-attendance';

    /**
     * Add or change an event's waiver. A waiver speaks for the group and has consequences for the people who accept it,
     * so it is a feature an administrator turns on for a leader: an administrator, or a leader given the permission. A
     * waiver already on an event keeps applying to those who sign up whoever may change it.
     */
    public function usesWaivers(): bool
    {
        return $this->group->status !== 'archived' && ($this->admin || ($this->isLeader() && $this->actor->can(self::USE_WAIVERS)));
    }

    /** Read the requests to join a group and decide them: the owner, co-organizers and moderators, and administrators. */
    public function decidesJoins(): bool
    {
        return $this->admin || $this->isLeader() || $this->role === 'moderator';
    }

    public function editsSettings(): bool
    {
        return $this->admin || $this->isLeader();
    }

    /** Schedule, change and cancel the group's events. A retired group is read only. */
    public function schedulesEvents(): bool
    {
        return $this->group->status !== 'archived' && ($this->admin || $this->isLeader());
    }

    /** Announce to the group and message the people at its events. Moderators only where the group allows it. */
    public function sendsMessages(): bool
    {
        return $this->group->status === 'active'
            && ($this->admin || $this->isLeader() || ($this->role === 'moderator' && $this->group->moderators_can_message));
    }

    /** Add an event: leaders, and members where the group allows it. */
    public function createsEvents(): bool
    {
        return $this->schedulesEvents()
            || ($this->role !== null && $this->group->members_can_schedule && $this->group->status !== 'archived');
    }

    /** An accepted host of this event, still a member of a group that is still meeting. */
    public function hostsEvent(Event $event): bool
    {
        return $this->role !== null && $this->group->status !== 'archived' && EventHosts::has($event, $this->actor, 'host');
    }

    /** Edit, cancel and restore this one event, and see its answers. */
    public function managesEvent(Event $event): bool
    {
        return $this->schedulesEvents() || $this->hostsEvent($event);
    }

    /** Change or stop every date of a repeating event. */
    public function changesSeries(Event $event): bool
    {
        return $this->schedulesEvents() || ($this->hostsEvent($event) && EventHosts::hostsSeries($event, $this->actor));
    }

    public function checksIn(Event $event): bool
    {
        return $this->managesEvent($event)
            || ($this->role !== null && $this->group->status !== 'archived' && EventHosts::has($event, $this->actor, 'helper'));
    }

    /** Message the people at this event. */
    public function messagesEvent(Event $event): bool
    {
        return $this->sendsMessages() || ($this->group->status === 'active' && $this->hostsEvent($event));
    }

    /** Where a leader chose it, the address and online link are for those going, and for those who run the event. */
    public function knowsPlace(Event $event, ?string $answer): bool
    {
        return ! $event->settings?->hide_location || $answer === 'going' || $this->editsSettings() || $this->hostsEvent($event);
    }

    public function assignsRoles(): bool
    {
        return $this->admin || $this->isOwner();
    }

    /** Remove or ban this member. Nobody does it to themselves (they leave), and nobody reaches upwards. */
    public function canRemove(GroupMembership $target): bool
    {
        if ($target->user_id === $this->actor->id) {
            return false;
        }

        return match (true) {
            $this->admin, $this->role === 'owner' => true,
            $this->role === 'co_organizer' => in_array($target->role, ['moderator', 'member'], true),
            $this->role === 'moderator' && $this->group->moderators_can_remove => $target->role === 'member',
            default => false,
        };
    }

    /** See the group's reports, less those kept for administrators. */
    public function handlesReports(): bool
    {
        return $this->admin || $this->isLeader() || $this->role === 'moderator';
    }

    private function isLeader(): bool
    {
        return in_array($this->role, GroupMembership::LEADERS, true);
    }
}
