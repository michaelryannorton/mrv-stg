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
    /** @return list<array{key: string, name: string, picture: ?string, role: ?string}> */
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

    /** The address of a person's host page: not their account number, and it cannot be worked out from it. */
    public static function key(User $user): string
    {
        return substr(hash_hmac('sha256', 'host:'.$user->id, (string) config('app.key')), 0, 20);
    }

    /**
     * What a host page tells a visitor: the name and picture, the groups that name them, and the coming public
     * events they host. Null when nobody with this address agreed to be named anywhere that is public.
     *
     * @return array{name: string, picture: ?string, groups: list<array{slug: string, name: string, role: string}>, events: list<array<string, mixed>>}|null
     */
    public static function page(string $key): ?array
    {
        $memberships = GroupMembership::query()->where('status', 'active')->where('named_publicly', true)
            ->whereIn('community_group_id', PublicGroup::listed()->where('visibility', 'public')->select('id'))
            ->whereRelation('user', 'suspended_at', null)
            ->with('user:id,name', 'user.profile', 'group')->get()
            ->filter(fn (GroupMembership $m) => hash_equals(self::key($m->user), $key));
        $user = $memberships->first()?->user;
        if ($user === null) {
            return null;
        }

        $leads = $memberships->filter(fn (GroupMembership $m) => in_array($m->role, GroupMembership::LEADERS, true));
        $events = $memberships->flatMap(fn (GroupMembership $m) => PublicGroupEvent::query($m->group)->where('events.status', 'scheduled')->upcoming()
            ->orderBy('start_at')->limit(50)->get()
            ->filter(fn (Event $event) => EventHosts::has($event, $user, 'host'))
            ->map(fn (Event $event) => [...PublicGroupEvent::line($event), 'group' => $m->group->name, 'slug' => $m->group->slug]))
            ->sortBy('start_at')->take(30)->values()->all();

        // A group is named where it names them on its page, and where they host something still to come.
        $groups = $memberships
            ->filter(fn (GroupMembership $m) => $leads->contains($m) || collect($events)->contains('slug', $m->group->slug))
            ->sortBy(fn (GroupMembership $m) => mb_strtolower($m->group->name))
            ->map(fn (GroupMembership $m) => [
                'slug' => $m->group->slug,
                'name' => $m->group->name,
                'role' => $leads->contains($m) ? GroupMembership::roleLabel($m->role) : null,
            ])->values()->all();

        return $groups === [] ? null : ['name' => $user->name, 'picture' => $user->profile?->pictureUrl(), 'groups' => $groups, 'events' => $events];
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
            'key' => self::key($m->user),
            'name' => $m->user->name,
            'picture' => $m->user->profile?->pictureUrl(),
            'role' => $withRole ? GroupMembership::roleLabel($m->role) : null,
        ])->values()->all();
    }
}
