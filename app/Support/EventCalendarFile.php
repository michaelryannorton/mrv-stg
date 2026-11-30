<?php

namespace App\Support;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Sabre\VObject\Component\VCalendar;

/**
 * One event as a calendar file (.ics) a visitor can add to their own calendar. It is written from the
 * public card (PublicEventCard), so it never holds anything the page itself does not show.
 */
class EventCalendarFile
{
    private const PRODUCT = '-//Mojave River Valley//Community Events//EN';

    private const UID_HOST = 'mojaverivervalley.org';

    public static function make(Event $event): string
    {
        $card = PublicEventCard::make($event);
        $calendar = new VCalendar(['PRODID' => self::PRODUCT, 'METHOD' => 'PUBLISH'], true);
        $entry = $calendar->createComponent('VEVENT', [], false);
        $calendar->add($entry);

        $entry->add('UID', $card['uuid'].'@'.self::UID_HOST);
        $entry->add('DTSTAMP', CarbonImmutable::now('UTC')->toDateTime());
        self::addTimes($entry, $card);
        $entry->add('SUMMARY', PlainText::line($card['title']) ?? 'Event');

        if ($card['calendar_location'] !== null) {
            $entry->add('LOCATION', PlainText::line($card['calendar_location']));
        }

        $url = $card['link']['url'] ?? null;
        $notes = array_filter([
            $card['description'],
            $card['check_eligibility'] ? 'Check eligibility with the organizer.' : null,
            $url ? 'More information: '.$url : null,
        ]);

        if ($notes !== []) {
            $entry->add('DESCRIPTION', implode("\n\n", $notes));
        }

        if ($url) {
            $entry->add('URL', $url);
        }

        if ($event->status === 'cancelled') {
            $entry->add('STATUS', 'CANCELLED');
        }

        return $calendar->serialize();
    }

    /**
     * Timed events are written in UTC, which every calendar program shows in its owner's own zone.
     * All-day events are written as dates in the event's zone, where the end is the day after the last.
     */
    private static function addTimes($entry, array $card): void
    {
        $zone = $card['timezone'] ?: 'America/Los_Angeles';
        $start = CarbonImmutable::instance($card['start_at']);
        $end = $card['end_at'] ? CarbonImmutable::instance($card['end_at']) : null;

        if ($end !== null && $end->lessThanOrEqualTo($start)) {
            $end = null;
        }

        if (! $card['all_day']) {
            $entry->add('DTSTART', $start->utc()->toDateTime());

            if ($end !== null) {
                $entry->add('DTEND', $end->utc()->toDateTime());
            }

            return;
        }

        $first = $start->setTimezone($zone);
        // Stored ends are the last second of the last day, or the midnight that closes it.
        $last = $end ? $end->subSecond()->setTimezone($zone) : $first;

        $entry->add('DTSTART', $first->format('Ymd'), ['VALUE' => 'DATE']);
        $entry->add('DTEND', $last->addDay()->format('Ymd'), ['VALUE' => 'DATE']);
    }
}
