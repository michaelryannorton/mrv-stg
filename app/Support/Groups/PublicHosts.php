<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who may be named to people outside a group: a group's owner and co-organizers, and an event's hosts, and of
 * those only the ones who were told and agreed (group_memberships.named_publicly). Members are never named.
 */
class PublicHosts
{
    /** @return list<array{name: string, picture: ?string, role: ?string}> */
    public static function ofGroup(CommunityGroup $group): array
    {
        $order = array_flip(GroupMembership::LEADERS);

        return self::cards(
            $group->activeMemberships()->whereIn('role', GroupMembership::LEADERS)->where('named_publicly', true)->whereRelation('user', 'suspended_at', null)->with('user:id,name', 'user.profile')->get()
                ->sortBy(fn (GroupMembership $m) => [$order[$m->role], mb_strtolower($m->user->name)]),
            true,
        );
    }

    /** @return list<array{name: string, picture: ?string, role: ?string}> */
    public static function ofEvent(CommunityGroup $group, Event $event): array
    {
        $hosts = EventHosts::for($event)->where('role', 'host')->where('status', 'accepted')->pluck('user_id');

        return self::cards(
            $group->activeMemberships()->whereIn('user_id', $hosts)->where('named_publicly', true)->whereRelation('user', 'suspended_at', null)->with('user:id,name', 'user.profile')->get()
                ->sortBy(fn (GroupMembership $m) => mb_strtolower($m->user->name)),
            false,
        );
    }

    /** Is this person a leader of the group, or a host of one of its events that is still to come? */
    public static function mayBeNamed(CommunityGroup $group, User $user): bool
    {
        $membership = $group->membershipFor($user);
        if ($membership === null) {
            return false;
        }
        if (in_array($membership->role, GroupMembership::LEADERS, true)) {
            return true;
        }

        $events = $group->events()->upcoming();

        return EventHost::where('user_id', $user->id)->where('role', 'host')->where('status', 'accepted')
            ->where(fn ($query) => $query->whereIn('event_id', (clone $events)->select('events.id'))
                ->orWhereIn('group_series_id', (clone $events)->whereNotNull('events.group_series_id')->select('events.group_series_id')))
            ->exists();
    }

    /** Records that a person accepting a role was told they are named, unless they have already answered. */
    public static function told(CommunityGroup $group, User $user): void
    {
        $group->activeMemberships()->where('user_id', $user->id)->whereNull('named_publicly')->update(['named_publicly' => true]);
    }

    private static function cards(Collection $memberships, bool $withRole): array
    {
        return $memberships->map(fn (GroupMembership $m) => [
            'name' => $m->user->name,
            'picture' => $m->user->profile?->pictureUrl(),
            'role' => $withRole ? GroupMembership::roleLabel($m->role) : null,
        ])->values()->all();
    }
}
