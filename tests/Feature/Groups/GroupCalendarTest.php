<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\Groups\CalendarFile;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GroupCalendarTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana] = [$this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    private function values(array $changes = []): array
    {
        return [
            'title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'place' => 'Example cafe',
            'address' => '123 Example Road', 'join_url' => 'https://meet.example.org/coffee', ...$changes,
        ];
    }

    private function event(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return $this->group->events()->latest('id')->firstOrFail();
    }

    private function download(Event $event, User $user): string
    {
        return $this->unfold($this->actingAs($user)->get("/groups/walkers/events/{$event->uuid}/calendar")->assertOk()->getContent());
    }

    private function unfold(string $file): string
    {
        return str_replace("\r\n ", '', $file);
    }

    /** @return array<string, string> the feeds a person is given, by name; "" is their own */
    private function links(User $user): array
    {
        $props = $this->actingAs($user)->get('/groups/calendar')->assertOk()->viewData('page')['props'];
        $links = $props['mine'] === null ? [] : ['' => $props['mine']];
        foreach ($props['groups'] as $group) {
            $links[$group['name']] = $group['url'];
        }

        return $links;
    }

    private function turnOn(User $user): array
    {
        $this->actingAs($user)->post('/groups/calendar')->assertRedirect();

        return $this->links($user);
    }

    /** A calendar app: not signed in. */
    private function fetch(string $url)
    {
        Auth::logout();
        $this->flushSession();

        return $this->get($url);
    }

    private function answer(Event $event, User $user, string $answer): void
    {
        $this->actingAs($user)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => $answer])->assertRedirect();
    }

    public function test_one_date_downloads_as_a_calendar_file(): void
    {
        $event = $this->event(['end_time' => '10:30', 'description' => "Bring a friend, or two;\nBEGIN:VEVENT"]);
        $file = $this->download($event, $this->ana);

        $this->assertStringContainsString("DTSTART:20261218T170000Z\r\n", $file);
        $this->assertStringContainsString("DTEND:20261218T183000Z\r\n", $file);
        $this->assertStringContainsString("SUMMARY:Coffee\r\n", $file);
        $this->assertStringContainsString('LOCATION:Example cafe\, 123 Example Road', $file);
        // What a person typed stays inside its own line.
        $this->assertStringContainsString('Bring a friend\, or two\;\nBEGIN:VEVENT', $file);
        $this->assertSame(1, substr_count($file, "\r\nBEGIN:VEVENT\r\n"));
        $this->assertStringContainsString("/events/{$event->uuid}/join", $file);
        $this->assertStringNotContainsString('meet.example.org', $file);

        $this->actingAs($this->person())->get("/groups/walkers/events/{$event->uuid}/calendar")->assertNotFound();
    }

    public function test_an_event_with_no_end_is_an_hour_long_and_long_lines_are_folded(): void
    {
        $event = $this->event(['title' => str_repeat('Caminata é ', 15)]);
        $raw = $this->actingAs($this->ana)->get("/groups/walkers/events/{$event->uuid}/calendar")->getContent();

        $this->assertStringContainsString("DTEND:20261218T180000Z\r\n", $raw);
        foreach (explode("\r\n", $raw) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertStringContainsString(trim(str_repeat('Caminata é ', 15)), $this->unfold($raw));
        // A carriage return is a line break to some readers, so it is written as one, escaped.
        $this->assertStringContainsString("X-WR-CALNAME:a\\nb\r\n", CalendarFile::make("a\rb", []));
    }

    public function test_a_hidden_address_stays_out_until_the_person_is_going(): void
    {
        $event = $this->event(['hide_location' => true]);

        $before = $this->download($event, $this->ana);
        $this->assertStringContainsString("LOCATION:Example cafe\r\n", $before);
        $this->assertStringNotContainsString('Example Road', $before);
        $this->assertStringNotContainsString('/join', $before);

        $this->answer($event, $this->ana, 'going');
        $after = $this->download($event, $this->ana);
        $this->assertStringContainsString('123 Example Road', $after);
        $this->assertStringContainsString('/join', $after);
    }

    public function test_links_are_off_until_asked_for_and_need_no_sign_in(): void
    {
        $event = $this->event();
        $this->event(['title' => 'Walk', 'date' => '2026-12-19']);
        $this->event(['title' => 'Plans', 'date' => '2026-12-20', 'draft' => true]);
        $this->assertSame([], $this->links($this->ana));

        $links = $this->turnOn($this->ana);
        $this->assertSame(['', 'Walkers'], array_keys($links));
        $this->answer($event, $this->ana, 'interested');

        $mine = $this->unfold($this->fetch($links[''])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->getContent());
        $this->assertStringContainsString("SUMMARY:Interested: Coffee\r\n", $mine);
        $this->assertStringContainsString('STATUS:TENTATIVE', $mine);
        $this->assertStringNotContainsString('Walk', str_replace('Walkers', '', $mine));

        $all = $this->unfold($this->fetch($links['Walkers'])->assertOk()->getContent());
        $this->assertStringContainsString("SUMMARY:Walk\r\n", $all);
        $this->assertStringNotContainsString('Plans', $all);

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");
        $this->assertStringContainsString('STATUS:CANCELLED', $this->fetch($links[''])->getContent());
    }

    public function test_the_feed_keeps_no_session_and_refuses_a_changed_address(): void
    {
        $links = $this->turnOn($this->ana);
        $response = $this->fetch($links[''])->assertOk();
        $this->assertSame([], $response->headers->getCookies());

        $this->fetch(str_replace("calendar/{$this->ana->id}/", "calendar/{$this->owner->id}/", $links['']))->assertForbidden();
        $this->fetch(explode('?', $links[''])[0])->assertForbidden();
        $this->fetch($links[''].'&group=walkers')->assertForbidden();
    }

    public function test_new_links_and_turning_off_stop_the_old_ones(): void
    {
        $first = $this->turnOn($this->ana)[''];
        $second = $this->turnOn($this->ana)[''];
        $this->assertNotSame($first, $second);
        $this->fetch($first)->assertNotFound();
        $this->fetch($second)->assertOk();

        $this->actingAs($this->ana)->delete('/groups/calendar')->assertRedirect();
        $this->fetch($second)->assertNotFound();
        // Turning them on again does not bring an old one back.
        $third = $this->turnOn($this->ana)[''];
        $this->fetch($second)->assertNotFound();
        $this->fetch($third)->assertOk();
        $this->assertSame(3, UserProfile::where('user_id', $this->ana->id)->value('calendar_version'));
    }

    public function test_leaving_a_group_takes_its_events_out_of_the_links(): void
    {
        $event = $this->event();
        $this->answer($event, $this->ana, 'going');
        $links = $this->turnOn($this->ana);

        $this->group->end($this->group->membershipFor($this->ana), 'removed');
        $this->assertStringNotContainsString('BEGIN:VEVENT', $this->fetch($links[''])->assertOk()->getContent());
        $this->fetch($links['Walkers'])->assertNotFound();
    }

    public function test_a_sign_up_link_is_shown_to_members_and_kept_from_the_public(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['signup_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('signup_url');

        $event = $this->event(['signup_url' => 'https://signup.example.org/race', 'audience' => 'public']);
        $page = $this->actingAs($this->ana)->get("/groups/walkers/events/{$event->uuid}")->viewData('page')['props']['event'];
        $this->assertSame('https://signup.example.org/race', $page['signupUrl']);
        $this->assertSame('signup.example.org', $page['signupSite']);
        $this->assertStringContainsString('Sign up: https://signup.example.org/race', $this->download($event, $this->ana));
        $this->assertStringNotContainsString('signup.example.org', json_encode(Event::whereKey($event->id)->firstOrFail()->toArray()));

        // It carries on to every date of a repeating event.
        $first = $this->event(['title' => 'Weekly', 'repeat' => 'weekly', 'signup_url' => 'https://signup.example.org/race']);
        $later = $this->group->events()->where('group_series_id', $first->group_series_id)->where('series_index', 3)->firstOrFail();
        $this->assertSame('https://signup.example.org/race', $later->settings->signup_url);
    }

    public function test_a_signed_out_person_returns_to_the_event_after_signing_in(): void
    {
        $event = $this->event();
        Auth::logout();
        $this->flushSession();
        $address = "/groups/walkers/events/{$event->uuid}";

        $this->get($address)->assertRedirect(route('login'))->assertSessionHas('url.intended', url($address));
    }
}
