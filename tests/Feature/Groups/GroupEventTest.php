<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupEventTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $co;

    private User $moderator;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->co, $this->moderator, $this->member] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->co, 'co_organizer');
        $this->group->appoint($this->moderator, 'moderator');
        $this->group->appoint($this->member, 'member');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_form_is_told_whether_members_are_emailed_at_all(): void
    {
        $this->actingAs($this->owner)->get('/groups/walkers/events/new')
            ->assertInertia(fn (Assert $page) => $page->component('groups/events/form')->where('group.active', true));

        $this->group->update(['status' => 'draft']);
        $this->actingAs($this->owner)->get('/groups/walkers/events/new')
            ->assertInertia(fn (Assert $page) => $page->where('group.active', false));
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return [
            'title' => 'River walk', 'description' => 'Bring water.', 'date' => '2026-12-19', 'start_time' => '09:00', 'end_time' => '11:00',
            'place' => 'Riverwalk trailhead', 'address' => '123 Example Road', 'join_url' => 'https://meet.example.org/walk',
            'audience' => 'group', 'draft' => false, ...$changes,
        ];
    }

    private function schedule(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->form($changes))->assertSessionHasNoErrors()->assertRedirect();

        return $this->group->events()->latest('id')->firstOrFail();
    }

    private function url(Event $event, string $rest = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$rest}";
    }

    public function test_the_owner_co_organizer_and_an_administrator_schedule_and_others_do_not(): void
    {
        foreach ([$this->owner, $this->co, $this->person('administrator')] as $leader) {
            $this->actingAs($leader)->get('/groups/walkers/events/new')->assertOk();
            $this->actingAs($leader)->post('/groups/walkers/events', $this->form())->assertSessionHasNoErrors();
        }
        foreach ([$this->moderator, $this->member] as $other) {
            $this->actingAs($other)->get('/groups/walkers/events/new')->assertForbidden();
            $this->actingAs($other)->post('/groups/walkers/events', $this->form())->assertForbidden();
        }
        $this->actingAs($this->person())->post('/groups/walkers/events', $this->form())->assertNotFound();
        $this->assertSame(3, $this->group->events()->count());
    }

    public function test_what_is_typed_in_pacific_time_is_stored_as_the_right_instant(): void
    {
        $event = $this->schedule();

        $this->assertSame('2026-12-19 17:00', $event->start_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-19 19:00', $event->end_at->utc()->format('Y-m-d H:i'));
        $this->actingAs($this->member)->get($this->url($event))->assertInertia(fn (Assert $page) => $page
            ->component('groups/events/show')
            ->where('event.when', 'Saturday, December 19, 2026 9:00 AM to 11:00 AM')
            ->where('event.address', '123 Example Road')
            ->where('event.joinUrl', route('groups.events.join', ['walkers', $event->uuid]))
            ->where('event.joinSite', 'meet.example.org')
            ->where('event.public', false)
            ->where('canManage', false));
    }

    public function test_the_form_refuses_a_past_date_a_backward_time_and_a_link_that_is_not_one(): void
    {
        $this->actingAs($this->owner)
            ->post('/groups/walkers/events', $this->form(['date' => '2026-12-13', 'end_time' => '08:00', 'join_url' => 'javascript:alert(1)']))
            ->assertSessionHasErrors(['date', 'end_time', 'join_url']);
        $this->assertSame(0, $this->group->events()->count());
    }

    public function test_the_group_page_lists_what_is_coming_and_what_was_and_keeps_drafts_from_members(): void
    {
        $this->schedule();
        $draft = $this->schedule(['title' => 'Not ready', 'draft' => true]);
        $this->schedule(['title' => 'Last week'])->update(['start_at' => '2026-12-05 17:00:00', 'end_at' => '2026-12-05 19:00:00']);

        $this->actingAs($this->member)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('events.upcoming', 1)->where('events.upcoming.0.title', 'River walk')
            ->has('events.past', 1)->where('events.past.0.title', 'Last week')
            ->where('scheduleUrl', null));
        $this->actingAs($this->member)->get($this->url($draft))->assertNotFound();
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('events.upcoming', 2));
        $this->actingAs($this->owner)->get($this->url($draft))->assertOk();
    }

    public function test_a_leader_changes_cancels_and_restores_an_event(): void
    {
        $event = $this->schedule();

        $this->actingAs($this->co)->put($this->url($event), $this->form(['title' => 'Longer walk', 'end_time' => '12:00']))->assertSessionHasNoErrors();
        $this->assertSame('Longer walk', $event->refresh()->title);

        $this->actingAs($this->co)->post($this->url($event, '/cancel'))->assertRedirect();
        $this->assertSame('cancelled', $event->refresh()->status);
        $this->actingAs($this->member)->get($this->url($event))->assertInertia(fn (Assert $page) => $page->where('event.cancelled', true));
        // Saving a cancelled event does not put it back on.
        $this->actingAs($this->co)->put($this->url($event), $this->form())->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $event->refresh()->status);

        $this->actingAs($this->co)->delete($this->url($event, '/cancel'))->assertRedirect();
        $this->assertSame('scheduled', $event->refresh()->status);
        $this->assertSame(['event_scheduled', 'event_changed', 'event_cancelled', 'event_changed', 'event_restored'],
            ModerationLog::orderBy('id')->pluck('action')->all());
    }

    public function test_members_change_nothing(): void
    {
        $event = $this->schedule();
        foreach ([$this->member, $this->moderator] as $other) {
            $this->actingAs($other)->get($this->url($event, '/edit'))->assertForbidden();
            $this->actingAs($other)->put($this->url($event), $this->form(['title' => 'Mine']))->assertForbidden();
            $this->actingAs($other)->post($this->url($event, '/cancel'))->assertForbidden();
            $this->actingAs($other)->delete($this->url($event))->assertForbidden();
        }
        $this->assertSame('River walk', $event->refresh()->title);
        $this->assertSame('scheduled', $event->status);
    }

    public function test_only_a_draft_is_deleted(): void
    {
        $event = $this->schedule();
        $this->actingAs($this->owner)->delete($this->url($event))->assertForbidden();

        $draft = $this->schedule(['draft' => true]);
        $this->actingAs($this->owner)->delete($this->url($draft))->assertRedirect('/groups/walkers');
        $this->assertSoftDeleted($draft);
    }

    public function test_an_event_is_reached_only_through_its_own_group(): void
    {
        $event = $this->schedule();
        $other = CommunityGroup::create(['name' => 'Readers', 'slug' => 'readers', 'status' => 'active']);
        $outsider = $this->person();
        $other->appoint($outsider, 'owner');

        $this->actingAs($outsider)->get($this->url($event))->assertNotFound();
        $this->actingAs($outsider)->get("/groups/readers/events/{$event->uuid}")->assertNotFound();
        $this->actingAs($outsider)->post("/groups/readers/events/{$event->uuid}/cancel")->assertNotFound();
        $this->assertSame('scheduled', $event->refresh()->status);
    }

    public function test_a_group_that_is_not_active_has_no_public_events_and_a_retired_one_takes_no_new_ones(): void
    {
        $this->group->update(['status' => 'draft']);
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->form(['audience' => 'public']))->assertSessionHasErrors('audience');

        $this->group->update(['status' => 'archived']);
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->form())->assertForbidden();
    }

    public function test_nothing_is_added_while_groups_is_switched_off(): void
    {
        config(['groups.enabled' => false]);

        $this->actingAs($this->owner)->get('/groups/walkers/events/new')->assertNotFound();
    }
}
