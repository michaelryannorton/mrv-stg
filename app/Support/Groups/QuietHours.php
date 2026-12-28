<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\GroupNotice;
use App\Models\UserProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The hours of the day, in Pacific time, in which a person asked for no email from groups. Email that falls in them is
 * held, not dropped, and goes out when the hours end. News that an event starting within the next twelve hours is
 * cancelled, put off or changed is not held, since waiting would make it useless.
 */
class QuietHours
{
    /** What may still be sent in quiet hours, when its event is near, and past the day's limit (GroupNotices::send). */
    public const URGENT_KINDS = ['cancelled', 'cancelled_series', 'postponed', 'rescheduled', 'changed', 'changed_series', 'restored'];

    private const URGENT_HOURS = 12;

    /** Hours 0 to 23, or an error text for a pair that cannot be used. */
    public static function valid(?int $from, ?int $until): bool
    {
        if ($from === null && $until === null) {
            return true;
        }

        return $from !== null && $until !== null && $from >= 0 && $from <= 23 && $until >= 0 && $until <= 23 && $from !== $until;
    }

    /** When the person's quiet hours end, if the moment is inside them; otherwise null. */
    public static function endsAt(?UserProfile $profile, CarbonInterface $at): ?CarbonImmutable
    {
        $from = $profile?->quiet_from;
        $until = $profile?->quiet_until;
        if ($from === null || $until === null || $from === $until) {
            return null;
        }
        $local = CarbonImmutable::instance($at)->setTimezone(GroupEvents::ZONE);
        $hour = $local->hour;
        $inside = $from < $until ? ($hour >= $from && $hour < $until) : ($hour >= $from || $hour < $until);
        if (! $inside) {
            return null;
        }
        $end = $local->setTime($until, 0);

        return ($end->lte($local) ? $end->addDay() : $end)->utc();
    }

    /** Is this email one that may go out inside quiet hours? */
    public static function urgent(GroupNotice $notice, CarbonInterface $now): bool
    {
        if (! in_array($notice->kind, self::URGENT_KINDS, true) || $notice->event_id === null) {
            return false;
        }
        $start = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereKey($notice->event_id)->value('start_at');

        return $start !== null && CarbonImmutable::parse($start)->lte($now->copy()->addHours(self::URGENT_HOURS));
    }
}
