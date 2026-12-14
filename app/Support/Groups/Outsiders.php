<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * People with an account who are not members of a group: what they may do at its public events, and taking their
 * answers back when an event stops being public.
 */
class Outsiders
{
    /** Neither a member, nor an administrator looking in. */
    public static function is(CommunityGroup $group, User $user): bool
    {
        return $group->membershipFor($user) === null && ! $user->hasRole('administrator');
    }

    public static function banned(CommunityGroup $group, User $user): bool
    {
        return $group->memberships()->where('user_id', $user->id)->where('status', 'banned')->exists();
    }

    /** May this person, outside the group, answer this event now? Accepting the terms is asked separately. */
    public static function mayAnswer(CommunityGroup $group, Event $event, User $user): bool
    {
        return self::is($group, $user)
            && ! self::banned($group, $user)
            && $group->outsiders_can_answer
            && ! $event->settings?->invite_only
            && EventResponses::isOpen($group, $event)
            && PublicGroupEvent::find($group, $event->uuid) !== null;
    }

    /**
     * After a group or an event changed: where an event to come is no longer public, takes outsiders off it and
     * tells those who meant to come.
     */
    public static function withdraw(CommunityGroup $group, ?Event $only = null): void
    {
        $members = $group->activeMemberships()->pluck('user_id');
        $events = Event::withoutGlobalScope(Event::PUBLIC_ONLY)
            ->where('community_group_id', $group->id)
            ->when($only, fn ($query) => $query->where('id', $only->id))
            ->where(fn ($ahead) => $ahead->where('start_at', '>', now())->orWhere('status', 'postponed'))
            ->get();

        foreach ($events as $event) {
            if ($group->visibility !== 'hidden' && $event->group_audience === 'public') {
                continue;
            }
            $rows = $event->responses()->whereNotIn('user_id', $members)->get();
            if ($rows->isEmpty()) {
                continue;
            }
            // All together, so that a place one of them leaves is not offered to another of them.
            $event->responses()->whereKey($rows->modelKeys())->delete();
            EventResponses::moveUp($event);
            GroupNotices::queue($event, $rows->whereIn('answer', GroupNotices::TOLD_OF_CHANGES)->pluck('user_id'), 'members_only');
        }
    }

    /** Turns off email from groups without signing in. Signed, so it works only as sent. */
    public static function settingsLink(User $user): string
    {
        return url(URL::signedRoute('groups.unsubscribe.answers.show', ['user' => $user->id], absolute: false));
    }
}
