<?php

namespace Tests\Feature\PublicPages;

use App\Models\HolidaySubmission;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;

/** From 2026-12-24 the Holiday Lights section is hidden (`services.holiday_lights.enabled` is false) until a new season. */
class HolidayLightsHiddenTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_off_unless_the_setting_is_turned_on(): void
    {
        $this->assertFalse(config('services.holiday_lights.enabled'));
    }

    public function test_the_public_pages_and_the_form_answer_not_found(): void
    {
        $this->get('/holiday-lights')->assertNotFound();
        $this->get('/holiday-lights/add')->assertNotFound();
        $this->post('/holiday-lights/add', ['kind' => 'display'])->assertNotFound();
        $this->assertSame(0, HolidaySubmission::count());
    }

    public function test_the_staff_screens_answer_not_found_even_for_an_administrator(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $submission = HolidaySubmission::create(['kind' => 'display', 'status' => HolidaySubmission::WAITING, 'contact_name' => 'Sample', 'contact_email' => 'a@groups.test', 'data' => []]);

        $this->actingAs($admin)->get('/manage/holiday')->assertNotFound();
        $this->actingAs($admin)->get('/manage/holiday/'.$submission->id)->assertNotFound();
        $this->actingAs($admin)->post('/manage/holiday/'.$submission->id.'/publish')->assertNotFound();
    }

    public function test_a_visitor_who_is_not_signed_in_gets_not_found_not_a_sign_in_redirect(): void
    {
        $this->get('/manage/holiday')->assertNotFound();
        $this->get('/manage/holiday/1')->assertNotFound();
    }

    public function test_its_addresses_answer_exactly_as_an_unknown_address_does(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $addresses = [['get', '/holiday-lights'], ['get', '/holiday-lights/add'], ['post', '/holiday-lights/add'], ['put', '/holiday-lights'], ['delete', '/holiday-lights/add'],
            ['get', '/manage/holiday'], ['get', '/manage/holiday/1'], ['get', '/manage/holiday/1/publish'], ['post', '/manage/holiday/1/publish']];

        foreach ([true, false] as $private) {
            config(['app.invite_only' => $private]);
            foreach ([null, $admin] as $user) {
                foreach ($addresses as [$method, $address]) {
                    $case = strtoupper($method)." $address, ".($private ? 'private' : 'open').', '.($user ? 'signed in' : 'signed out');
                    $this->assertSame($this->answer($method, '/no-such-page', $user), $this->answer($method, $address, $user), $case);
                }
            }
        }
    }

    /** @return array{int, list<string>, string} The status, the header names and the page, with the address taken out. */
    private function answer(string $method, string $address, ?User $user): array
    {
        BladeRouteGenerator::$generated = false; // Otherwise only the first page of a process carries the full route list.
        $this->app['auth']->forgetGuards();
        $user ? $this->actingAs($user) : null;
        $response = $this->call(strtoupper($method), $address);
        $names = array_keys($response->headers->all());
        sort($names);
        $body = str_replace([str_replace('/', '\\/', $address), $address], '', (string) $response->getContent());

        return [$response->getStatusCode(), $names, preg_replace('/[A-Za-z0-9]{40}/', '', $body)];
    }

    public function test_no_queue_count_and_no_page_prop_mentions_the_section(): void
    {
        HolidaySubmission::create(['kind' => 'display', 'status' => HolidaySubmission::WAITING, 'contact_name' => 'Sample', 'contact_email' => 'a@groups.test', 'data' => []]);
        $admin = User::factory()->create()->assignRole('administrator');

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertInertia(function (Assert $page) {
            $props = $page->toArray()['props'];
            $this->assertArrayNotHasKey('holiday', $props['queues']);
            $this->assertStringNotContainsStringIgnoringCase('holiday', json_encode($props));
        });
    }

    public function test_the_page_answers_when_the_setting_is_on(): void
    {
        $this->withoutVite();
        config(['services.holiday_lights.enabled' => true]);

        $this->get('/holiday-lights')->assertOk()->assertInertia(fn (Assert $page) => $page->component('holiday-lights/index'));
    }

    public function test_nothing_the_browser_is_given_names_the_section(): void
    {
        // The built files, the page routes the browser may call (Ziggy) and the home page's data.
        foreach (['public/build', 'config/ziggy.php', 'resources/js', 'resources/css'] as $path) {
            $found = trim((string) shell_exec('grep -rli holiday '.escapeshellarg(base_path($path)).' 2>/dev/null'));
            $this->assertSame('', $found, $path.' names the Holiday Lights section: '.$found);
        }

        $this->get('/')->assertOk();
        $this->assertStringNotContainsStringIgnoringCase('holiday', $this->get('/')->getContent());
    }

    public function test_the_map_refresh_is_scheduled_only_while_the_section_is_on(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'holiday:sync'));
        $this->assertCount(1, $events);
        $event = $events->first();

        $this->travelTo('2026-12-24 12:00');
        $this->assertFalse($event->filtersPass($this->app));

        config(['services.holiday_lights.enabled' => true]);
        $this->assertTrue($event->filtersPass($this->app));

        $this->travelTo('2026-07-01 12:00');
        $this->assertFalse($event->filtersPass($this->app));
    }
}
