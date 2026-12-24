<?php

namespace Tests\Feature\PublicPages;

use App\Models\User;
use App\Support\HolidayLights;
use App\Support\ScheduleMinutes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The Holiday Lights page and the read of the organizers' Google map. Every place here is made up. */
class HolidayLightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The pages are held out of the build (held/holiday-lights/README.md), so there is no Vite entry to find.
        $this->withoutVite();
        config(['services.holiday_lights.enabled' => true]);
        Storage::fake('local');
    }

    private function kml(): string
    {
        $mark = fn (string $name, string $description, string $at) => '<Placemark><name>'.$name.'</name><description><![CDATA['
            .$description.']]></description><Point><coordinates>'.$at.',0</coordinates></Point></Placemark>';

        return '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Tour</name>'
            .'<Folder><name>Victorville Displays </name>'
            .$mark('Older Answers House', 'HOURS: Dusk to 10pm<br><br>Description: Inflatable decorations, Themed scenes (e.g., one, two), Tin soldiers — A yard full of them — Walk-up friendly: Yes', '-117.30,34.50')
            .$mark('Newer Answers House', 'Hours: 5-9<br><br>Description: Many lights<br><br>Special features: Music-synced lights. Tune in<br><br>Walk-up friendly: No<br><br>Anything else: Headlights off', '-117.31,34.51')
            .$mark('Shorter Answers House', 'HOURS: 5-9<br><br>Description: Drive past. Features: music-synced lights. Walk-up friendly: No.', '-117.32,34.52')
            .'<Placemark><name>No Pin</name></Placemark>'
            .'</Folder><Folder><name>Pahrump Valley Events</name>'
            .$mark('Made Up Fair', 'Date and time: Dec 11, 4pm<br><br>Cost: free<br><br>Description: Cocoa &amp; cookies<br><br>Tickets: javascript:alert(1)', '-115.98,36.21')
            .$mark('Ticketed Fair', 'Dates and times: Dec 12<br><br>Description: <b>Bold</b> fun<br><br>Tickets: https://tickets.example.org/fair', '-115.99,36.20')
            .'</Folder></Document></kml>';
    }

    public function test_a_place_is_read_from_each_style_of_answer(): void
    {
        $places = collect((new HolidayLights)->parse($this->kml()))->keyBy('name');

        $this->assertCount(5, $places);

        $older = $places['Older Answers House'];
        $this->assertSame(['display', 'Victorville', 'Victor Valley', [34.5, -117.3]], [$older['kind'], $older['town'], $older['area'], $older['point']]);
        $this->assertSame('Dusk to 10pm', $older['hours']);
        $this->assertSame(['Inflatable decorations', 'Themed scenes', 'Tin soldiers'], $older['features']);
        $this->assertSame('A yard full of them', $older['about']);
        $this->assertSame('Yes', $older['walkUp']);

        $newer = $places['Newer Answers House'];
        $this->assertSame(['Music-synced lights'], $newer['features']);
        $this->assertSame('Many lights', $newer['about']);
        $this->assertSame("Tune in\nHeadlights off", $newer['notes']);
        $this->assertSame('No', $newer['walkUp']);

        $shorter = $places['Shorter Answers House'];
        $this->assertSame(['Drive past.', ['Music-synced lights'], 'No'], [$shorter['about'], $shorter['features'], $shorter['walkUp']]);

        $fair = $places['Made Up Fair'];
        $this->assertSame(['event', 'Pahrump Valley', 'free', 'Cocoa & cookies'], [$fair['kind'], $fair['area'], $fair['cost'], $fair['about']]);
        $this->assertNull($fair['tickets'], 'Only a web address may become a link.');

        $this->assertSame('https://tickets.example.org/fair', $places['Ticketed Fair']['tickets']);
        $this->assertSame('Bold fun', $places['Ticketed Fair']['about']);
    }

    public function test_something_that_is_not_the_map_gives_no_places(): void
    {
        $lights = new HolidayLights;

        $this->assertSame([], $lights->parse('<html><body>Sign in</body></html>'));
        $this->assertSame([], $lights->parse('not xml'));
        $this->assertSame([], $lights->parse(''));
        $this->assertSame([], $lights->parse('<!DOCTYPE kml [<!ENTITY a "b">]><kml/>'));
    }

    public function test_the_sync_saves_the_places_and_a_bad_answer_keeps_them(): void
    {
        Http::fakeSequence()->push($this->kml())->push('Server error', 500)->push('<html></html>');

        $this->artisan('holiday:sync')->expectsOutput('Saved 5 places.')->assertSuccessful();
        $this->artisan('holiday:sync')->assertFailed();
        $this->artisan('holiday:sync')->assertFailed();

        $this->assertCount(5, (new HolidayLights)->snapshot()['places']);
    }

    public function test_the_page_shows_the_saved_places(): void
    {
        $lights = new HolidayLights;
        $lights->store($lights->parse($this->kml()));
        $this->travelTo('2026-12-07 12:00', fn () => $this->actingAs(User::factory()->create())->get('/holiday-lights')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('holiday-lights/index')
                ->has('places', 5)
                ->where('signupsOpen', true)
                ->where('mapUrl', HolidayLights::mapUrl())));
    }

    public function test_the_season_comes_from_the_settings_for_both_pages(): void
    {
        config(['services.holiday_lights.year' => 2027, 'services.holiday_lights.signups_close' => '2027-12-22']);
        $user = User::factory()->create();

        foreach (['/holiday-lights', '/holiday-lights/add'] as $address) {
            $this->actingAs($user)->get($address)
                ->assertInertia(fn (Assert $page) => $page->where('season', ['year' => 2027, 'closes' => 'Wednesday, December 22']));
        }
    }

    public function test_signups_close_after_the_last_day_in_pacific_time(): void
    {
        $user = User::factory()->create();
        $open = fn (bool $expected) => fn () => $this->actingAs($user)->get('/holiday-lights')
            ->assertInertia(fn (Assert $page) => $page->where('signupsOpen', $expected)->has('places', 0));

        $this->travelTo('2026-12-24 07:00 UTC', $open(true)); // still December 23 in California
        $this->travelTo('2026-12-24 09:00 UTC', $open(false));
    }

    public function test_the_invite_only_gate_covers_the_page(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/holiday-lights')->assertRedirect(route('login'));
    }

    public function test_the_map_is_read_twice_an_hour(): void
    {
        $this->assertSame('8,38 * * * *', ScheduleMinutes::holidayCron('production'));
        $this->assertSame('21,51 * * * *', ScheduleMinutes::holidayCron('staging'));
    }
}
