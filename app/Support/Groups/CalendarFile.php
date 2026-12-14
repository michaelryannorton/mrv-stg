<?php

namespace App\Support\Groups;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Sabre\VObject\Component\VCalendar;

/**
 * A calendar file (RFC 5545) of group events, written by the same library as the public calendar files
 * (App\Support\EventCalendarFile). Times are in UTC, and each date of an event is its own entry.
 */
class CalendarFile
{
    /**
     * @param  list<array{uid: string, start: CarbonInterface, end: CarbonInterface, changed: CarbonInterface, summary: string,
     *     location: ?string, description: string, url: string, status: 'CONFIRMED'|'TENTATIVE'|'CANCELLED'}>  $entries
     */
    public static function make(string $name, array $entries): string
    {
        $calendar = new VCalendar(['PRODID' => '-//Mojave River Valley//Groups//EN', 'METHOD' => 'PUBLISH'], true);
        $calendar->add('X-WR-CALNAME', self::clean($name));
        $calendar->add('REFRESH-INTERVAL', 'PT6H', ['VALUE' => 'DURATION']);
        $calendar->add('X-PUBLISHED-TTL', 'PT6H');

        foreach ($entries as $entry) {
            $item = $calendar->createComponent('VEVENT', [], false);
            $calendar->add($item);
            $item->add('UID', $entry['uid']);
            $item->add('DTSTAMP', self::time($entry['changed']));
            $item->add('LAST-MODIFIED', self::time($entry['changed']));
            $item->add('SEQUENCE', $entry['changed']->getTimestamp());
            $item->add('DTSTART', self::time($entry['start']));
            $item->add('DTEND', self::time($entry['end']));
            $item->add('SUMMARY', self::clean($entry['summary']));
            $item->add('DESCRIPTION', self::clean($entry['description']));
            $item->add('URL', $entry['url']);
            $item->add('STATUS', $entry['status']);
            if (filled($entry['location'])) {
                $item->add('LOCATION', self::clean($entry['location']));
            }
        }

        return $calendar->serialize();
    }

    private static function time(CarbonInterface $at): DateTimeInterface
    {
        return $at->copy()->utc()->toDateTime();
    }

    /** The library escapes what a person typed; a bare carriage return and other control characters are settled first. */
    private static function clean(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value) ?? '';
    }
}
