<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Sabre\VObject\Reader;
use Tests\TestCase;

/** "Add to calendar": one published event as an .ics file holding only what the public card shows. */
class EventCalendarFileTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::create($attributes + [
            'title' => 'Story Time', 'slug' => 'story-'.Str::random(6), 'timezone' => 'America/Los_Angeles',
            'start_at' => '2026-12-05 18:00:00', 'end_at' => '2026-12-05 19:30:00',
            'editorial_status' => 'published', 'status' => 'scheduled',
        ]);
    }

    private function file(Event $event): string
    {
        return $this->get(route('events.calendar', $event->uuid))->assertOk()->getContent();
    }

    public function test_a_published_event_downloads_as_a_calendar_file(): void
    {
        $venue = Venue::create(['name' => 'Hesperia Library', 'slug' => 'hesperia-library', 'city' => 'Hesperia', 'address_line_1' => '9650 7th Ave.', 'state' => 'CA', 'postal_code' => '92345', 'phone' => '760-555-0100']);
        $event = $this->event(['venue_id' => $venue->id, 'description' => '<p>Songs, books; and crafts.</p>', 'canonical_url' => 'https://example.org/story']);

        $response = $this->get(route('events.calendar', $event->uuid))->assertOk();

        $this->assertSame('text/calendar; charset=utf-8', strtolower($response->headers->get('Content-Type')));
        $this->assertSame('attachment; filename="story-time.ics"', $response->headers->get('Content-Disposition'));

        $calendar = Reader::read($response->getContent());
        $this->assertSame([], array_filter($calendar->validate(), fn (array $problem) => $problem['level'] > 2));
        $this->assertCount(1, $calendar->VEVENT);
        $entry = $calendar->VEVENT;
        $this->assertSame($event->uuid.'@mojaverivervalley.org', (string) $entry->UID);
        $this->assertSame('20261205T180000Z', (string) $entry->DTSTART);
        $this->assertSame('20261205T193000Z', (string) $entry->DTEND);
        $this->assertSame('Story Time', (string) $entry->SUMMARY);
        $this->assertSame('Hesperia Library, 9650 7th Ave., Hesperia, CA 92345', (string) $entry->LOCATION);
        $this->assertSame("Songs, books; and crafts.\n\nMore information: https://example.org/story", (string) $entry->DESCRIPTION);
        $this->assertSame('https://example.org/story', (string) $entry->URL);
        $this->assertStringNotContainsString('555-0100', $response->getContent());
    }

    public function test_the_location_without_a_street_address_online_and_named_by_its_address(): void
    {
        $location = function (array $venue): string {
            $made = Venue::create($venue + ['slug' => 'venue-'.Str::random(6)]);

            return (string) Reader::read($this->file($this->event(['venue_id' => $made->id])))->VEVENT->LOCATION;
        };

        $this->assertSame('Town Park, Hesperia', $location(['name' => 'Town Park', 'city' => 'Hesperia']));
        $this->assertSame('Online', $location(['name' => 'Online', 'venue_type' => 'online', 'address_line_1' => '1 Server Road']));
        $this->assertSame(
            '17380 Darwin Ave., Hesperia, CA 92345',
            $location(['name' => '17380 Darwin Ave', 'address_line_1' => '17380 Darwin Ave.', 'city' => 'Hesperia', 'state' => 'CA', 'postal_code' => '92345']),
        );
    }

    public function test_an_all_day_event_is_written_as_dates_ending_the_day_after_the_last(): void
    {
        // Three days, stored as the feeds store them: Pacific midnight to the last minute of the third day.
        $event = $this->event(['all_day' => true, 'start_at' => '2026-12-01 08:00:00', 'end_at' => '2026-12-04 07:59:00']);
        $file = $this->file($event);

        $this->assertStringContainsString('DTSTART;VALUE=DATE:20261201', $file);
        $this->assertStringContainsString('DTEND;VALUE=DATE:20261204', $file);

        // An end on the closing midnight, and no end at all.
        $midnight = $this->file($this->event(['all_day' => true, 'start_at' => '2026-12-01 08:00:00', 'end_at' => '2026-12-02 08:00:00']));
        $this->assertStringContainsString('DTEND;VALUE=DATE:20261202', $midnight);
        $open = $this->file($this->event(['all_day' => true, 'start_at' => '2026-12-01 08:00:00', 'end_at' => null]));
        $this->assertStringContainsString('DTEND;VALUE=DATE:20261202', $open);
    }

    public function test_a_timed_event_without_an_end_has_none(): void
    {
        $this->assertStringNotContainsString('DTEND', $this->file($this->event(['end_at' => null])));
    }

    public function test_text_from_a_feed_cannot_add_lines_to_the_file(): void
    {
        $event = $this->event(['title' => "Fair\r\nATTENDEE:mailto:x@example.org", 'description' => "Line one\r\nBEGIN:VALARM"]);
        $calendar = Reader::read($this->file($event));

        $this->assertArrayNotHasKey('ATTENDEE', $calendar->VEVENT);
        $this->assertCount(0, $calendar->VEVENT->select('VALARM'));
        $this->assertSame('Fair ATTENDEE:mailto:x@example.org', (string) $calendar->VEVENT->SUMMARY);
    }

    public function test_long_text_is_folded_without_breaking_characters(): void
    {
        $text = str_repeat('Música en el desierto — ', 20);
        $file = $this->file($this->event(['description' => $text]));

        foreach (explode("\r\n", $file) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertSame(trim($text), (string) Reader::read($file)->VEVENT->DESCRIPTION);
    }

    public function test_an_event_that_is_not_published_is_not_found(): void
    {
        foreach ([['editorial_status' => 'pending_review'], ['status' => 'candidate'], ['status' => 'draft']] as $hidden) {
            $this->get(route('events.calendar', $this->event($hidden)->uuid))->assertNotFound();
        }
        $this->get('/events/'.Str::uuid().'/calendar.ics')->assertNotFound();
        $this->get('/events/12/calendar.ics')->assertNotFound();
    }

    public function test_the_invite_only_gate_covers_it(): void
    {
        $event = $this->event();
        config(['app.invite_only' => true]);

        $this->get(route('events.calendar', $event->uuid))->assertRedirect(route('login'));
    }
}
