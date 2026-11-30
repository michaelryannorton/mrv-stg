<?php

namespace Tests\Feature\Ingestion;

use App\Services\Ingestion\IcsCollector;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A date, or a time with no time zone, in a calendar feed belongs to the region; neither is read as UTC. */
class IcsRegionTimesTest extends TestCase
{
    /** @return array<string, array{0: bool, 1: string, 2: ?string}> by identifier: all day, start and end in Pacific */
    private function read(string $events): array
    {
        Http::fake(['*' => Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n")]);
        $pacific = fn ($time) => $time?->copy()->setTimezone('America/Los_Angeles')->format('Y-m-d H:i:s');

        return collect((new IcsCollector)->fetch('https://example.org/feed.ics'))
            ->mapWithKeys(fn (array $item) => [$item['external_id'] => [$item['all_day'], $pacific($item['start_at']), $pacific($item['end_at'])]])
            ->all();
    }

    private function item(string $uid, string $lines): string
    {
        return "BEGIN:VEVENT\r\nUID:{$uid}\r\nSUMMARY:{$uid}\r\n{$lines}END:VEVENT\r\n";
    }

    public function test_all_day_items_start_and_end_on_their_own_days(): void
    {
        $this->travelTo('2026-11-29 20:00:00');

        $read = $this->read(
            $this->item('one', "DTSTART;VALUE=DATE:20261205\r\nDTEND;VALUE=DATE:20261206\r\n")
            .$this->item('three', "DTSTART;VALUE=DATE:20261205\r\nDTEND;VALUE=DATE:20261208\r\n")
            .$this->item('open', "DTSTART;VALUE=DATE:20261205\r\n")
            .$this->item('same', "DTSTART;VALUE=DATE:20261205\r\nDTEND;VALUE=DATE:20261205\r\n")
            .$this->item('weekly', "DTSTART;VALUE=DATE:20261205\r\nDTEND;VALUE=DATE:20261206\r\nRRULE:FREQ=WEEKLY;COUNT=2\r\n")
        );

        $this->assertSame([true, '2026-12-05 00:00:00', '2026-12-05 23:59:59'], $read['one']);
        $this->assertSame([true, '2026-12-05 00:00:00', '2026-12-07 23:59:59'], $read['three']);
        $this->assertSame($read['one'], $read['open']);
        $this->assertSame($read['one'], $read['same']);
        // The identifiers of repeats are what they were, so stored events are matched and not doubled.
        $this->assertSame([true, '2026-12-05 00:00:00', '2026-12-05 23:59:59'], $read['weekly-20261205T000000']);
        $this->assertSame([true, '2026-12-12 00:00:00', '2026-12-12 23:59:59'], $read['weekly-20261212T000000']);
    }

    public function test_a_time_without_a_zone_is_a_time_in_the_region(): void
    {
        $this->travelTo('2026-11-29 20:00:00');

        $read = $this->read(
            $this->item('winter', "DTSTART:20261205T100000\r\nDTEND:20261205T113000\r\n")
            .$this->item('summer', "DTSTART:20270405T100000\r\n")
        );

        $this->assertSame([false, '2026-12-05 10:00:00', '2026-12-05 11:30:00'], $read['winter']);
        $this->assertSame([false, '2027-04-05 10:00:00', null], $read['summer']);
    }

    public function test_a_repeating_time_without_a_zone_keeps_its_changed_date_and_its_original_text(): void
    {
        $this->travelTo('2026-11-29 20:00:00');
        Http::fake(['*' => Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
            .$this->item('club', "DTSTART:20261205T100000\r\nDTEND:20261205T110000\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\nEXDATE:20261219T100000\r\n")
            .$this->item('club', "RECURRENCE-ID:20261212T100000\r\nDTSTART:20261212T140000\r\nDTEND:20261212T150000\r\n")
            ."END:VCALENDAR\r\n")]);

        $items = (new IcsCollector)->fetch('https://example.org/feed.ics');
        $starts = array_map(fn (array $item) => $item['start_at']->copy()->setTimezone('America/Los_Angeles')->format('m-d H:i'), $items);

        // The excluded date is gone and the moved one is at its new time, with the change kept beside the series.
        $this->assertSame(['12-05 10:00', '12-12 14:00'], $starts);
        $this->assertStringContainsString('RECURRENCE-ID:20261212T100000', $items[1]['raw']);
        $this->assertStringNotContainsString('RECURRENCE-ID', $items[0]['raw']);
    }

    public function test_timed_items_are_unchanged(): void
    {
        $this->travelTo('2026-11-29 20:00:00');

        $read = $this->read(
            $this->item('zulu', "DTSTART:20261205T180000Z\r\nDTEND:20261205T190000Z\r\n")
            .$this->item('zoned', "DTSTART;TZID=America/Los_Angeles:20261205T100000\r\n")
        );

        $this->assertSame([false, '2026-12-05 10:00:00', '2026-12-05 11:00:00'], $read['zulu']);
        $this->assertSame([false, '2026-12-05 10:00:00', null], $read['zoned']);
    }
}
