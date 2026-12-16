<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\ModerationLog;
use App\Models\User;

/** Events a group's leaders keep at the top of its page. */
class PinnedEvents
{
    public const MOST = 3;

    /** May this person pin the event? Those who moderate the group, for an event still ahead. */
    public static function mayPin(CommunityGroup $group, Event $event, User $user): bool
    {
        return $group->status === 'active' && $event->status === 'scheduled' && $event->lastMoment()->isFuture() && Conversations::moderates($group, $user);
    }

    /** False when three are already pinned. */
    public static function set(CommunityGroup $group, Event $event, User $actor, bool $on): bool
    {
        $settings = $event->settings()->firstOrCreate([]);
        if (($settings->pinned_at !== null) === $on) {
            return true;
        }
        if ($on && self::count($group) >= self::MOST) {
            return false;
        }
        $settings->update(['pinned_at' => $on ? now() : null]);
        ModerationLog::record($on ? 'event_pinned' : 'event_unpinned', $group, $actor, null, $event->title);

        return true;
    }

    private static function count(CommunityGroup $group): int
    {
        return $group->events()->where('events.status', 'scheduled')->whereHas('settings', fn ($settings) => $settings->whereNotNull('pinned_at'))
            ->get()->filter(fn (Event $event) => $event->lastMoment()->isFuture())->count();
    }

    /**
     * What this person is shown at the top: pinned events that have not ended and that they may know of.
     *
     * @return list<array{uuid: string, title: string, when: string}>
     */
    public static function for(CommunityGroup $group, User $viewer): array
    {
        return $group->events()->with('settings')->where('events.status', 'scheduled')
            ->whereHas('settings', fn ($settings) => $settings->whereNotNull('pinned_at'))->orderBy('start_at')->get()
            ->filter(fn (Event $event) => $event->lastMoment()->isFuture() && EventInvites::sees($group, $event, $viewer))
            ->map(fn (Event $event) => ['uuid' => $event->uuid, 'title' => $event->title, 'when' => GroupEvents::when($event)])
            ->values()->all();
    }
}
