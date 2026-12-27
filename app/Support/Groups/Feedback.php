<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventFeedback;
use App\Models\User;
use App\Support\Safety\ContentHolds;

/** Private feedback after an event: written by those who were there, read by those who run it. */
class Feedback
{
    public const DAYS_OPEN = 30;

    /** Members who said they were going, or were checked in, for a month after the event ends. */
    public static function mayGive(CommunityGroup $group, Event $event, User $user): bool
    {
        return $group->status !== 'archived'
            && $group->membershipFor($user) !== null
            && self::isOpen($event)
            && ($event->responses()->where('user_id', $user->id)->where('answer', 'going')->exists()
                || EventCheckin::where('event_id', $event->id)->where('user_id', $user->id)->exists());
    }

    public static function isOpen(Event $event): bool
    {
        return $event->status === 'scheduled'
            && $event->lastMoment()->isPast()
            && $event->lastMoment()->copy()->addDays(self::DAYS_OPEN)->isFuture();
    }

    /** One each. Writing again changes what was there; one that a leader removed stays removed. */
    public static function give(Event $event, User $user, ?int $rating, ?string $comment, bool $anonymous): bool
    {
        $mine = EventFeedback::firstOrNew(['event_id' => $event->id, 'user_id' => $user->id]);
        if ($mine->removed_at !== null) {
            return false;
        }
        $changed = ! $mine->exists || (string) $mine->comment !== (string) $comment;
        $mine->fill(['rating' => $rating, 'comment' => $comment, 'anonymous' => $anonymous])->save();
        // Held by the site if a new account wrote contact details in it: the hosts see it only when a reviewer approves it.
        ContentHolds::screenRow('feedback', $mine, $user, $event->community_group_id, (string) $comment, $changed);

        return true;
    }

    /**
     * The person's own part and, for those who run the event, what people wrote. Where a name was left off, neither the
     * name nor the time is sent, and the order says nothing about when it was written.
     *
     * @return array<string, mixed>|null null where there is nothing to show this person
     */
    public static function view(CommunityGroup $group, Event $event, User $user): ?array
    {
        $may = self::mayGive($group, $event, $user);
        $runs = GroupRules::for($group, $user)->managesEvent($event);
        if (! $may && ! ($runs && $event->lastMoment()->isPast())) {
            return null;
        }
        $mine = EventFeedback::where('event_id', $event->id)->where('user_id', $user->id)->first();
        $rows = $runs
            ? EventFeedback::with('user:id,name')->where('event_id', $event->id)->whereNull('removed_at')
                ->whereNotIn('id', ReportedItems::of($user, 'feedback'))->orderBy('uuid')->get()
            : collect();

        return [
            'canGive' => $may && $mine?->removed_at === null,
            'until' => $event->lastMoment()->copy()->addDays(self::DAYS_OPEN)->setTimezone(GroupEvents::ZONE)->isoFormat('LL'),
            'mine' => $mine && $mine->removed_at === null
                ? ['rating' => $mine->rating, 'comment' => $mine->comment ?? '', 'anonymous' => $mine->anonymous]
                : null,
            'removed' => $mine?->removed_at !== null,
            'received' => $runs ? [
                'count' => $rows->count(),
                'average' => $rows->whereNotNull('rating')->isEmpty() ? null : round($rows->whereNotNull('rating')->avg('rating'), 1),
                'entries' => $rows->map(fn (EventFeedback $row) => [
                    'uuid' => $row->uuid,
                    'name' => $row->anonymous ? null : $row->user?->name,
                    'rating' => $row->rating,
                    'comment' => $row->comment,
                    'own' => $row->user_id === $user->id,
                ])->values(),
            ] : null,
        ];
    }
}
