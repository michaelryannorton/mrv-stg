<?php

namespace App\Services\Ingestion;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;

class IcsCollector
{
    /** The zone of a date, or of a time written without one: the calendar is a regional one. */
    private const REGION = 'America/Los_Angeles';

    /**
     * Fetch and normalize every event occurrence from an ICS feed. Recurring events (RRULE) are
     * expanded into individual concrete occurrences via sabre/vobject's own expand() — per
     * community/reference/Community Information Platform - Database Schema section 106, actual
     * occurrences should become real event rows, not a stored recurrence rule the app has to
     * re-derive later.
     *
     * @return list<array{external_id: string, title: string, description: ?string,
     *     start_at: Carbon, end_at: ?Carbon, all_day: bool, location: ?string, url: ?string,
     *     timezone: string, raw: string, raw_stable: string}>
     */
    public function fetch(string $feedUrl, int $expandWindowDays = 180, ?FeedArchive $archive = null): array
    {
        $response = Http::timeout(20)->get($feedUrl);

        if (! $response->successful()) {
            throw new RuntimeException("ICS fetch failed with HTTP {$response->status()}");
        }

        $archive?->add('calendar', $response->body());
        $calendar = Reader::read($response->body());
        // Taken before expansion, which drops the recurrence rule and other parts of the original.
        $originals = $this->originals($calendar);

        // expand() replaces RRULE-based events with one concrete VEVENT per occurrence in this
        // window, each carrying its own DTSTART and a RECURRENCE-ID distinguishing it from its
        // siblings — this is also safe to call on calendars with no recurring events at all.
        // The region is given for times written without a zone; left out, they are read as UTC.
        $calendar = $calendar->expand(
            now()->toDateTimeImmutable(),
            now()->addDays($expandWindowDays)->toDateTimeImmutable(),
            $this->region(),
        );

        $occurrences = [];

        foreach ($calendar->select('VEVENT') as $vevent) {
            $normalized = $this->normalize($vevent);

            if ($normalized !== null) {
                $raw = $this->raw($originals, $vevent);
                $normalized['raw'] = $raw;
                // Google writes the time of the download into DTSTAMP, which is not a change.
                $normalized['raw_stable'] = preg_replace('/^DTSTAMP[;:][^\r\n]*\r?\n/m', '', $raw);
                $occurrences[] = $normalized;
            }
        }

        return $occurrences;
    }

    /**
     * The feed's own VEVENTs by UID: the series (or single event) and its changed occurrences.
     *
     * @return array<string, array{main: ?string, changed: array<int, string>}>
     */
    private function originals(Component $calendar): array
    {
        $originals = [];

        foreach ($calendar->select('VEVENT') as $vevent) {
            $uid = (string) $vevent->UID;
            $originals[$uid] ??= ['main' => null, 'changed' => []];

            if (isset($vevent->{'RECURRENCE-ID'})) {
                $originals[$uid]['changed'][$vevent->{'RECURRENCE-ID'}->getDateTime($this->region())->getTimestamp()] = $vevent->serialize();
            } else {
                $originals[$uid]['main'] = $vevent->serialize();
            }
        }

        return $originals;
    }

    /** What the feed sent for one occurrence: its series, and the change to this date if there is one. */
    private function raw(array $originals, VEvent $occurrence): string
    {
        $original = $originals[(string) $occurrence->UID] ?? ['main' => null, 'changed' => []];
        $at = isset($occurrence->{'RECURRENCE-ID'}) ? $occurrence->{'RECURRENCE-ID'}->getDateTime($this->region())->getTimestamp() : null;
        $raw = ($original['main'] ?? '').($at !== null ? ($original['changed'][$at] ?? '') : '');

        return $raw !== '' ? $raw : $occurrence->serialize();
    }

    /**
     * An all-day event is written as dates with no time zone. They are days here in the region: read as
     * UTC midnight they would fall on the evening before. DTEND is the day after the last one; the end is
     * stored as the last second of the last day, like the other collectors' all-day events.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private function days(VEvent $vevent): array
    {
        $first = $vevent->DTSTART->getDateTime($this->region());
        $after = isset($vevent->DTEND) ? $vevent->DTEND->getDateTime($this->region()) : null;

        // No end, or an end on the first day itself, means one day.
        if ($after === null || $after <= $first) {
            $after = $first->modify('+1 day');
        }

        return [$first, $after->modify('-1 second')];
    }

    private function region(): \DateTimeZone
    {
        return new \DateTimeZone(self::REGION);
    }

    private function normalize(VEvent $vevent): ?array
    {
        if (! isset($vevent->DTSTART)) {
            return null;
        }

        $allDay = ! $vevent->DTSTART->hasTime();
        [$startDateTime, $endDateTime] = $allDay ? $this->days($vevent) : [
            $vevent->DTSTART->getDateTime(),
            isset($vevent->DTEND) ? $vevent->DTEND->getDateTime() : null,
        ];

        $uid = (string) $vevent->UID;
        $recurrenceId = isset($vevent->{'RECURRENCE-ID'}) ? $vevent->{'RECURRENCE-ID'}->getDateTime()->format('Ymd\THis') : null;

        // A bare UID is only unique per recurring *series*; distinguish individual occurrences the
        // same way the ICS itself does, via RECURRENCE-ID, so they don't collide in event_sources'
        // (source_id, external_id) uniqueness constraint.
        $externalId = $recurrenceId ? "{$uid}-{$recurrenceId}" : $uid;

        // This is a hyper-regional calendar — nobody wants times displayed in UTC, ever. expand()
        // has turned every timed value into UTC (a time written without a zone was read as the
        // region's first), and some source feeds (Startup Mojave's included) write UTC with a Z
        // instead of naming their zone, so UTC falls back to the region's own timezone for display.
        // The stored instant (start_at) is unaffected; only the display timezone changes.
        $timezoneName = $startDateTime->getTimezone()->getName();
        $timezone = $timezoneName === 'UTC' ? self::REGION : $timezoneName;

        return [
            'external_id' => $externalId,
            'title' => isset($vevent->SUMMARY) ? (string) $vevent->SUMMARY : 'Untitled event',
            'description' => isset($vevent->DESCRIPTION) ? (string) $vevent->DESCRIPTION : null,
            'start_at' => Carbon::instance($startDateTime),
            'end_at' => $endDateTime ? Carbon::instance($endDateTime) : null,
            'all_day' => $allDay,
            'location' => isset($vevent->LOCATION) ? (string) $vevent->LOCATION : null,
            'url' => isset($vevent->URL) ? (string) $vevent->URL : null,
            'timezone' => $timezone,
        ];
    }
}
