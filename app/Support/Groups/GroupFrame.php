<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\GroupQuestion;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The header and tabs shared by a group's signed-in screens: what the group is, the main actions the person's role
 * allows, and how much waits under Manage. Null on every other page, and for anyone who cannot open the group.
 */
class GroupFrame
{
    /** @return array<string, mixed>|null */
    public static function forRequest(Request $request): ?array
    {
        $user = $request->user();
        $route = $request->route();
        if ($user === null || $route === null || ! str_starts_with((string) $route->getName(), 'groups.') || ! MemberAccess::maySeeGroups($user)) {
            return null;
        }

        $group = $route->parameter('group');
        if (is_string($group)) {
            $group = CommunityGroup::where('slug', $group)->first();
        }

        return $group instanceof CommunityGroup && $group->visibleTo($user) ? self::for($group, $user) : null;
    }

    /** @return array<string, mixed> */
    public static function for(CommunityGroup $group, User $user): array
    {
        $rules = GroupRules::for($group, $user);
        $membership = $group->membershipFor($user);
        $reports = $rules->handlesReports();

        $waiting = [
            'held' => $reports ? LeaderWaiting::held($group) : 0,
            'reports' => $reports
                ? Report::where('community_group_id', $group->id)->where('admin_only', false)->whereIn('status', Report::WAITING)->count()
                : 0,
            'questions' => $rules->editsSettings()
                ? GroupQuestion::where('community_group_id', $group->id)->whereNull('replied_at')->count()
                : 0,
            'joins' => $rules->decidesJoins() ? Applications::waiting($group) : 0,
        ];

        return [
            'name' => $group->name,
            'slug' => $group->slug,
            'city' => $group->city,
            'categories' => $group->categories()->pluck('name')->sort()->values(),
            'memberCount' => $group->activeMemberships()->count(),
            'role' => $membership ? GroupMembership::roleLabel($membership->role) : null,
            'status' => $group->status,
            'closing' => $group->status === 'active' ? GroupClosing::dayText($group) : null,
            'scheduleUrl' => $rules->createsEvents() ? route('groups.events.create', $group->slug) : null,
            'announceUrl' => $rules->sendsMessages() ? route('groups.messages.create', $group->slug) : null,
            'inviteUrl' => config('groups.enabled') && $group->maySendInvitations($user) ? route('groups.invitations.index', $group->slug) : null,
            'manages' => $rules->managesMembers() || $rules->editsSettings() || $reports || $rules->sendsMessages() || $user->hasRole('administrator') || ($rules->decidesJoins() && ($group->admission === 'approval' || $waiting['joins'] > 0)),
            'waiting' => $waiting,
        ];
    }
}
