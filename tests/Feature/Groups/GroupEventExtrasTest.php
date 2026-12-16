<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\EventGuests;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** A draft that goes out on its day, a description read as formatted text, and guests a leader adds by name. */
class GroupEventExtrasTest extends TestCase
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

    private function event(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', ['title' => 'Coffee', 'date' => '2026-12-20', 'start_time' => '09:00', 'audience' => 'group', ...$changes])
            ->assertSessionHasNoErrors();

        return $this->group->events()->orderBy('id', 'desc')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    public function test_a_draft_with_a_day_is_published_by_the_scheduler_and_members_are_told(): void
    {
        $event = $this->event(['draft' => true, 'publish_at' => '2026-12-15T10:00']);
        $this->assertSame('draft', $event->status);
        $this->assertSame('2026-12-15T10:00', GroupEvents::formValues($event)['publish_at']);

        CarbonImmutable::setTestNow('2026-12-15 09:00:00');
        $this->assertSame(0, GroupEvents::publishDue(), 'the day is 10:00 Pacific, which is 18:00 UTC');
        CarbonImmutable::setTestNow('2026-12-15 18:05:00');
        $this->assertSame(1, GroupEvents::publishDue());

        $event->refresh();
        $this->assertSame('scheduled', $event->status);
        $this->assertNull($event->settings->publish_at);
        $this->assertTrue(GroupNotice::where('event_id', $event->id)->where('user_id', $this->ana->id)->where('kind', 'new_event')->exists());
        $this->assertSame(0, GroupEvents::publishDue());
    }

    public function test_the_day_must_be_ahead_before_the_start_and_within_a_year(): void
    {
        $base = ['title' => 'Coffee', 'date' => '2026-12-20', 'start_time' => '09:00', 'audience' => 'group', 'draft' => true];
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'publish_at' => '2026-12-13T10:00'])->assertSessionHasErrors('publish_at');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'publish_at' => '2026-12-20T10:00'])->assertSessionHasErrors('publish_at');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'date' => '2028-01-01', 'publish_at' => '2027-12-20T10:00'])->assertSessionHasErrors('publish_at');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'publish_at' => '2026-12-18T10:00'])->assertSessionHasNoErrors();
    }

    public function test_a_published_event_keeps_no_day_and_a_draft_that_started_is_not_published(): void
    {
        $this->assertNull($this->event(['publish_at' => '2026-12-18T10:00'])->settings->publish_at);

        $late = $this->event(['draft' => true, 'publish_at' => '2026-12-15T10:00', 'date' => '2026-12-16']);
        CarbonImmutable::setTestNow('2026-12-17 08:00:00');
        $this->assertSame(0, GroupEvents::publishDue());
        $this->assertSame('draft', $late->refresh()->status);
        $this->assertNull($late->settings->publish_at);
    }

    public function test_a_formatted_description_is_sent_as_elements_without_pictures_or_markup(): void
    {
        $text = "Bring **water**.\n\n- a hat\n- a map\n\n![tracker](https://example.com/p.gif)\n\n<script>alert(1)</script>";
        $plain = $this->event(['description' => $text]);
        $this->actingAs($this->ana)->get($this->url($plain))->assertInertia(fn ($page) => $page->where('event.descriptionNodes', null));

        $formatted = $this->event(['description' => $text, 'formatted' => true]);
        $page = $this->actingAs($this->ana)->get($this->url($formatted))->viewData('page')['props']['event'];
        $json = json_encode($page['descriptionNodes']);
        $this->assertStringContainsString('water', $json);
        $this->assertStringNotContainsString('example.com/p.gif', $json);
        $this->assertStringNotContainsString('"img"', $json);
        $this->assertStringContainsString('<script>', $json, 'markup is kept as visible text, not run');
    }

    public function test_a_public_event_page_gets_the_formatted_description_and_no_added_guest_names(): void
    {
        $this->group->update(['visibility' => 'public', 'listed' => true]);
        $event = $this->event(['audience' => 'public', 'description' => 'Bring **water**.', 'formatted' => true]);
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Zebediah Added']);

        $response = $this->actingAs($this->owner)->get($this->url($event).'?view=public')->assertOk();
        $this->assertStringContainsString('water', json_encode($response->viewData('page')['props']['event']['descriptionNodes']));
        $this->assertStringNotContainsString('Zebediah', $response->getContent());
    }

    public function test_a_leader_adds_a_guest_by_name_and_it_takes_a_place(): void
    {
        $event = $this->event(['capacity' => 2]);
        $this->actingAs($this->ana)->post($this->url($event, '/response'), ['answer' => 'going']);

        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => ' Joe Walker '])->assertSessionHas('success');
        $this->assertSame('Joe Walker', EventGuest::firstOrFail()->name);
        $rsvp = $this->actingAs($this->owner)->get($this->url($event))->viewData('page')['props']['rsvp'];
        $this->assertSame(2, $rsvp['goingCount']);
        $this->assertTrue($rsvp['full']);
        $this->assertSame('Joe Walker', $rsvp['added'][0]['name']);

        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Another'])->assertSessionHas('error');
        $this->assertSame(1, EventGuest::count());
    }

    public function test_an_added_guest_can_hold_the_last_place_against_the_waitlist_and_leaving_lets_someone_in(): void
    {
        $event = $this->event(['capacity' => 1]);
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Joe']);
        $this->actingAs($this->ana)->post($this->url($event, '/response'), ['answer' => 'going']);
        $this->assertSame('waitlisted', $event->responses()->where('user_id', $this->ana->id)->value('answer'));

        $this->actingAs($this->owner)->delete($this->url($event, '/guests/'.EventGuest::firstOrFail()->id))->assertSessionHas('success');
        $this->assertSame('going', $event->responses()->where('user_id', $this->ana->id)->value('answer'));
    }

    public function test_only_those_who_run_the_event_see_or_change_added_guests(): void
    {
        $event = $this->event();
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Joe']);

        $this->actingAs($this->ana)->post($this->url($event, '/guests'), ['name' => 'Sneaky'])->assertForbidden();
        $this->actingAs($this->ana)->delete($this->url($event, '/guests/'.EventGuest::firstOrFail()->id))->assertForbidden();
        $this->assertNull($this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props']['rsvp']['added']);
    }

    public function test_names_are_deleted_ninety_days_after_the_event(): void
    {
        $event = $this->event();
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Joe']);

        CarbonImmutable::setTestNow('2027-03-01 12:00:00');
        $this->assertSame(0, EventGuests::purge());
        CarbonImmutable::setTestNow('2027-03-25 12:00:00');
        $this->assertSame(1, EventGuests::purge());
        $this->assertSame(0, EventGuest::count());
    }
}
