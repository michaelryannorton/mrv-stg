<?php

namespace Tests\Feature\Events;

use App\Models\Category;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What /events sends to the browser. The page used to receive whole event models, including
 * moderation and ingestion columns; it now gets the explicit field list in PublicEventCard, so a
 * column added to the events table later stays private until someone adds it there on purpose.
 */
class PublicEventPayloadTest extends TestCase
{
    use RefreshDatabase;

    private const CARD_KEYS = [
        'all_day', 'audiences', 'calendar_location', 'categories', 'check_eligibility', 'description', 'end_at', 'excerpt', 'id', 'is_free', 'link',
        'online', 'organizer', 'place', 'point', 'slug', 'start_at', 'tags', 'timezone', 'title', 'uuid', 'venue',
    ];

    /** An event with every internal column filled in, so a leak shows up as a key or a value. */
    private function loadedEvent(): Event
    {
        $unique = Str::lower(Str::random(6));
        $venue = Venue::create([
            'name' => 'Civic Hall', 'slug' => 'civic-hall-'.$unique, 'city' => 'Victorville', 'address_line_1' => '100 Hall Street',
            'phone' => 'LEAK-VENUE-PHONE', 'latitude' => 34.5, 'longitude' => -117.3,
        ]);
        $organizer = Organization::create([
            'name' => 'Town Group', 'slug' => 'town-group-'.$unique, 'email' => 'leak-org@example.test', 'phone' => 'LEAK-ORG-PHONE',
        ]);

        $event = Event::create([
            'title' => 'Payload check',
            'slug' => 'payload-check-'.Str::random(4),
            'short_description' => 'Short and public',
            'description' => '<p>The public <b>description</b></p><script>LEAK-SCRIPT</script><!-- LEAK-COMMENT -->',
            'start_at' => now('America/Los_Angeles')->addDay()->setTime(12, 0),
            'timezone' => 'America/Los_Angeles',
            'venue_id' => $venue->id,
            'organizer_id' => $organizer->id,
            'location_name_override' => 'LEAK-LOCATION-OVERRIDE',
            'address_override' => 'LEAK-ADDRESS-OVERRIDE',
            'latitude' => 34.1,
            'longitude' => -117.1,
            'canonical_url' => 'https://example.org/payload',
            'ticket_url' => 'https://example.org/LEAK-TICKETS',
            'price_min' => 12.5,
            'accessibility_notes' => 'LEAK-ACCESSIBILITY',
            'primary_image_path' => 'LEAK-IMAGE-PATH',
            'status' => 'published',
            'editorial_status' => 'published',
            'verification_status' => 'LEAK-VERIFICATION',
            'access_scope' => 'public',
            'overridden_fields' => ['title', 'LEAK-OVERRIDDEN'],
            'stale_fields' => ['LEAK-STALE'],
        ]);
        $event->categories()->attach(Category::firstOrCreate(['slug' => 'arts'], ['name' => 'Arts'])->id);

        return $event;
    }

    public static function views(): array
    {
        return ['list' => ['list'], 'table' => ['table'], 'map' => ['map'], 'day' => ['day'], 'week' => ['week'], 'month' => ['month']];
    }

    #[DataProvider('views')]
    public function test_every_view_sends_exactly_the_card_fields_and_nothing_internal(string $view): void
    {
        $this->loadedEvent();
        $captured = null;

        $response = $this->get(route('events.index', ['view' => $view, 'date' => now('America/Los_Angeles')->addDay()->toDateString()]));
        $response->assertInertia(function (Assert $page) use (&$captured) {
            $captured = $page->toArray()['props']['events'];
        });

        $this->assertCount(1, $captured);
        $keys = array_keys($captured[0]);
        sort($keys);
        $this->assertSame(self::CARD_KEYS, $keys);

        $this->assertSame(['city', 'id', 'name'], collect(array_keys($captured[0]['venue']))->sort()->values()->all());
        $this->assertSame(['id', 'name'], collect(array_keys($captured[0]['organizer']))->sort()->values()->all());
        $this->assertSame(['id', 'name', 'slug'], collect(array_keys($captured[0]['categories'][0]))->sort()->values()->all());

        $page = json_encode($response->viewData('page'));
        foreach (['LEAK', 'overridden_fields', 'stale_fields', 'editorial_status', 'access_scope', 'verification_status', 'created_by_user_id', 'leak-org@example.test'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $page, "The page payload contains {$forbidden}");
        }
    }

    public function test_the_public_values_still_arrive(): void
    {
        $this->loadedEvent();

        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.0.title', 'Payload check')
            ->where('events.0.excerpt', 'Short and public')
            ->where('events.0.description', 'The public description')
            ->where('events.0.place', 'Civic Hall, Victorville')
            // The venue's postal address is public since 2026-11-29, for calendar entries; the event's own is not.
            ->where('events.0.calendar_location', 'Civic Hall, 100 Hall Street, Victorville')
            ->where('events.0.check_eligibility', false)
            ->where('events.0.link', ['url' => 'https://example.org/payload', 'kind' => 'event'])
            ->where('events.0.venue.name', 'Civic Hall')
            ->where('events.0.venue.city', 'Victorville')
            ->where('events.0.organizer.name', 'Town Group')
            ->where('events.0.categories.0.slug', 'arts'));
    }

    public function test_only_the_venues_map_point_is_sent_and_none_for_the_online_venue(): void
    {
        $event = $this->loadedEvent();

        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.0.point', [34.5, -117.3])
            ->where('events.0.online', false));

        $event->venue->update(['venue_type' => 'online']);
        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.0.point', null)
            ->where('events.0.online', true));

        // The event's own coordinates are never the point.
        $event->update(['venue_id' => null]);
        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page->where('events.0.point', null));
    }

    public function test_every_view_has_descriptions_so_a_search_finds_the_same_events_in_each(): void
    {
        $this->loadedEvent();
        $date = now('America/Los_Angeles')->addDay()->toDateString();

        foreach (['list', 'table', 'map', 'day', 'week', 'month'] as $view) {
            $this->get(route('events.index', ['view' => $view, 'date' => $date]))->assertInertia(fn (Assert $page) => $page
                ->where('events.0.description', 'The public description'));
        }
    }

    public function test_search_and_filter_choices_do_not_narrow_what_is_sent(): void
    {
        $this->loadedEvent();

        $this->get(route('events.index').'?q=nothing&category=none-such&city=Elsewhere&when=range&free=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events', 1)->missing('filters'));
    }

    public function test_the_feed_location_stands_in_for_a_missing_venue_and_eligibility_is_flagged(): void
    {
        $event = $this->loadedEvent();
        $event->update(['venue_id' => null, 'location_name_override' => 'Cafe,<br>1 Main St', 'access_scope' => 'public_with_eligibility']);

        $this->get(route('events.index'))->assertInertia(fn (Assert $page) => $page
            ->where('events.0.place', 'Cafe, 1 Main St')
            ->where('events.0.check_eligibility', true)
            ->missing('events.0.access_scope'));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_events(): void
    {
        $this->loadedEvent();
        $this->get(route('events.index')); // warm one-time caches before counting

        $count = function (): int {
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });
            $this->get(route('events.index'))->assertOk();

            return $queries;
        };

        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->loadedEvent();
        }
        $this->assertSame($few, $count());
    }
}
