<?php

namespace Tests\Feature\PublicPages;

use App\Models\HolidaySubmission;
use App\Models\User;
use App\Notifications\HolidaySignupWaiting;
use App\Services\Places\Geocoder;
use App\Support\HolidayLights;
use App\Support\SubmissionFormGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The Holiday Light Tour signup form and its review. Every person and address here is made up. */
class HolidaySignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The pages are held out of the build (held/holiday-lights/README.md), so there is no Vite entry to find.
        $this->withoutVite();
        config(['services.holiday_lights.enabled' => true]);
        Storage::fake('local');
        $this->travelTo('2026-12-07 12:00');
        $this->geocoder(['latitude' => 34.5, 'longitude' => -117.3, 'matched_address' => null]);
    }

    private function geocoder(?array $answer): void
    {
        $this->app->bind(Geocoder::class, fn () => new class($answer) implements Geocoder
        {
            public function __construct(private readonly ?array $answer) {}

            public function name(): string
            {
                return 'test';
            }

            public function locate(string $address): ?array
            {
                return $this->answer;
            }
        });
    }

    private function listing(array $over = []): array
    {
        return [
            'title' => 'Test Glow House', 'address' => '1 Made Up Way', 'town' => 'Victorville', 'state' => 'CA',
            'walk_up' => 'yes', 'features' => ['Music-synced lights'], 'radio' => '88.1 FM', 'about' => 'Lots of lights', ...$over,
        ];
    }

    private function event(array $over = []): array
    {
        return [
            'title' => 'Test Carol Concert', 'address' => '2 Made Up Way', 'town' => 'Hesperia', 'state' => 'CA',
            'event_type' => 'Concert or performance', 'organizer' => 'A made-up choir', 'venue' => 'Test Hall',
            'first_date' => '2026-12-12', 'hours' => '6 to 8 pm', 'about' => 'Carols', 'setting' => 'Indoors',
            'links' => "https://www.example.org/choir\njavascript:alert(1)", ...$over,
        ];
    }

    private function send(string $kind, array $data, array $over = []): TestResponse
    {
        return $this->post(route('holiday.store'), [
            'kind' => $kind, 'contact_name' => 'Pat Tester', 'contact_email' => 'pat@example.org', 'agreed' => true,
            'form_token' => SubmissionFormGuard::issue(now()->subMinute()), ...$data, ...$over,
        ]);
    }

    private function reviewer(string $role = 'editor'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function shown(): array
    {
        return (new HolidayLights)->places();
    }

    public function test_each_path_is_stored_and_shows_nothing_yet(): void
    {
        $this->send('display', $this->listing())->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->send('event', $this->event())->assertSessionHasNoErrors();
        $this->send('change', ['change_action' => 'remove', 'address' => '1 Made Up Way', 'town' => 'Pahrump', 'state' => 'NV', 'message' => 'Please'])
            ->assertSessionHasNoErrors();
        $this->send('question', ['message' => 'When?', 'wants_reply' => true], ['agreed' => false])->assertSessionHasNoErrors();

        $this->assertSame(4, HolidaySubmission::where('status', 'waiting')->count());
        $this->assertArrayNotHasKey('contact_email', HolidaySubmission::first()->data);
        $this->assertSame([], $this->shown());
    }

    public function test_what_each_path_requires(): void
    {
        $this->send('display', [], ['agreed' => false])->assertSessionHasErrors(['title', 'address', 'town', 'walk_up', 'agreed']);
        $this->send('event', [])->assertSessionHasErrors(['title', 'event_type', 'first_date', 'hours', 'about']);
        $this->send('change', [])->assertSessionHasErrors(['change_action', 'address', 'message']);
        $this->send('question', [])->assertSessionHasErrors(['message']);
        $this->send('display', $this->listing(['town' => 'Other']))->assertSessionHasErrors('town_other');
        $this->send('event', $this->event(['ticket_url' => 'javascript:alert(1)']))->assertSessionHasErrors('ticket_url');
        $this->send('event', $this->event(['last_date' => '2026-12-01']))->assertSessionHasErrors('last_date');
        $this->assertSame(0, HolidaySubmission::count());
    }

    public function test_an_address_typed_without_https_gets_it(): void
    {
        $this->send('event', $this->event([
            'ticket_url' => 'example.com/tickets?show=1', 'photo_url' => 'www.example.org/flyer.jpg',
            'links' => "facebook.com/choir,\nFind us: www.example.org/choir.\nhttp://example.net",
        ]))->assertSessionHasNoErrors();

        $data = HolidaySubmission::sole()->data;
        $this->assertSame('https://example.com/tickets?show=1', $data['ticket_url']);
        $this->assertSame('https://www.example.org/flyer.jpg', $data['photo_url']);
        $this->assertSame("https://facebook.com/choir\nFind us: https://www.example.org/choir\nhttp://example.net", $data['links']);
    }

    public function test_other_text_in_the_links_box_is_accepted_and_left_as_typed(): void
    {
        $this->send('event', $this->event(['links' => "none.\n@choir on Instagram,\npat@example.org"]))->assertSessionHasNoErrors();
        $this->assertSame("none.\n@choir on Instagram,\npat@example.org", HolidaySubmission::sole()->data['links']);

        $this->send('event', $this->event(['ticket_url' => 'pat@example.org']))
            ->assertSessionHasErrors(['ticket_url' => 'Please paste a web address, such as facebook.com/yourpage.']);
    }

    public function test_a_refusal_is_worded_as_a_request(): void
    {
        $this->send('event', $this->event(['event_type' => 'Other']), ['contact_name' => ''])->assertSessionHasErrors([
            'contact_name' => 'Please tell us your name.',
            'event_type_other' => 'Please tell us what kind of event it is.',
        ]);

        foreach (['display', 'event', 'change', 'question'] as $kind) {
            $this->send($kind, [], ['contact_name' => '', 'contact_email' => '', 'agreed' => false]);
            foreach (session('errors')->all() as $message) {
                $this->assertStringStartsWith('Please ', $message);
            }
            $this->app['session.store']->forget('errors');
        }
    }

    public function test_a_script_stores_nothing(): void
    {
        $this->send('display', $this->listing(), ['homepage_url' => 'https://spam.example'])->assertSessionHas('success');
        $this->send('display', $this->listing(), ['form_token' => SubmissionFormGuard::issue()])->assertSessionHas('error');
        $this->assertSame(0, HolidaySubmission::count());
    }

    public function test_after_the_last_day_only_changes_and_questions_are_taken(): void
    {
        $this->travelTo('2026-12-24 12:00');

        $this->get(route('holiday.create'))->assertInertia(fn (Assert $page) => $page->where('signupsOpen', false));
        $this->send('display', $this->listing())->assertSessionHasErrors('kind');
        $this->send('question', ['message' => 'Next year?'])->assertSessionHasNoErrors();
    }

    public function test_publishing_puts_a_signup_on_the_page_without_the_senders_details(): void
    {
        $this->send('display', $this->listing());
        $this->send('event', $this->event());
        $reviewer = $this->reviewer();

        foreach (HolidaySubmission::all() as $submission) {
            $this->actingAs($reviewer)->post(route('holiday.manage.publish', $submission), $submission->data)
                ->assertRedirect(route('holiday.manage.index'));
        }

        $page = $this->actingAs($reviewer)->get('/holiday-lights');
        $page->assertInertia(fn (Assert $p) => $p->has('places', 2));
        $this->assertStringNotContainsString('pat@example.org', json_encode($page->viewData('page')['props']['places']));
        $this->assertStringNotContainsString('Pat Tester', json_encode($page->viewData('page')['props']['places']));

        [$display, $event] = $this->shown();
        $this->assertSame(['Test Glow House', 'Victor Valley', 'Yes', '88.1 FM'], [$display['name'], $display['area'], $display['walkUp'], $display['radio']]);
        $this->assertSame('Dec 12 · 6 to 8 pm', $event['hours']);
        $this->assertSame([['url' => 'https://www.example.org/choir', 'label' => 'example.org']], $event['links']);
    }

    public function test_an_address_that_is_not_found_waits_for_a_typed_pin(): void
    {
        $this->geocoder(null);
        $this->send('display', $this->listing());
        $submission = HolidaySubmission::sole();
        $this->actingAs($this->reviewer());

        $this->post(route('holiday.manage.publish', $submission), $submission->data)->assertSessionHas('error');
        $this->assertSame('waiting', $submission->fresh()->status);

        $this->post(route('holiday.manage.publish', $submission), [...$submission->data, 'latitude' => '34.6', 'longitude' => '-117.4']);
        $this->assertSame(['published', 34.6], [$submission->fresh()->status, $submission->fresh()->latitude]);

        // A corrected address drops the old pin unless a new one is typed.
        $this->put(route('holiday.manage.update', $submission), [...$submission->data, 'address' => '9 Other Way', 'latitude' => 34.6, 'longitude' => -117.4]);
        $this->assertNull($submission->fresh()->latitude);
    }

    public function test_an_ended_event_drops_off_and_a_closed_listing_is_not_shown(): void
    {
        $this->send('event', $this->event());
        $submission = HolidaySubmission::sole();
        $this->actingAs($this->reviewer())->post(route('holiday.manage.publish', $submission), $submission->data);
        $this->assertCount(1, $this->shown());

        $this->travelTo('2026-12-13 12:00');
        $this->assertSame([], $this->shown());

        $this->travelTo('2026-12-07 12:00');
        $this->post(route('holiday.manage.close', $submission));
        $this->assertSame([], $this->shown());
    }

    public function test_a_place_entered_in_both_is_shown_once(): void
    {
        $mark = fn (string $name, string $at) => "<Placemark><name>{$name}</name><Point><coordinates>{$at}</coordinates></Point></Placemark>";
        $lights = new HolidayLights;
        $lights->store($lights->parse('<kml xmlns="http://www.opengis.net/kml/2.2"><Folder><name>Victorville Displays</name>'
            .$mark('Test Glow House!', '-117.3015,34.5').$mark('Neighbour', '-117.31,34.5').'</Folder></kml>'));

        $this->send('display', $this->listing());
        $submission = HolidaySubmission::sole();
        $this->actingAs($this->reviewer())->post(route('holiday.manage.publish', $submission), $submission->data);

        $this->assertSame(['Test Glow House', 'Neighbour'], array_column($this->shown(), 'name'));
    }

    public function test_a_saved_copy_without_the_newer_fields_still_shows(): void
    {
        (new HolidayLights)->store([['id' => 'old', 'name' => 'Old Copy', 'kind' => 'display', 'point' => [34.5, -117.3]]]);

        $this->assertSame([[], ''], [$this->shown()[0]['links'], $this->shown()[0]['venue']]);
    }

    public function test_only_administrators_and_editors_reach_the_review(): void
    {
        $this->send('display', $this->listing());
        $id = HolidaySubmission::sole()->id;

        $this->get('/manage/holiday')->assertRedirect(route('login'));
        $this->actingAs($this->reviewer('curator'))->get('/manage/holiday')->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/manage/holiday/{$id}/publish")->assertForbidden();
        $this->actingAs($this->reviewer('administrator'))->get('/manage/holiday')->assertOk();
        $this->get("/manage/holiday/{$id}")->assertOk();
        $this->delete("/manage/holiday/{$id}")->assertRedirect();
        $this->assertSame(0, HolidaySubmission::count());
    }

    public function test_the_administrators_hear_once_per_batch_and_for_every_change_request(): void
    {
        Notification::fake();
        $admin = $this->reviewer('administrator');

        $this->send('display', $this->listing());
        $this->send('event', $this->event());
        Notification::assertSentToTimes($admin, HolidaySignupWaiting::class, 1);

        $this->send('change', ['change_action' => 'remove', 'address' => '1 Made Up Way', 'town' => 'Victorville', 'state' => 'CA', 'message' => 'Please']);
        Notification::assertSentToTimes($admin, HolidaySignupWaiting::class, 2);
    }
}
