<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupApplication;
use App\Models\User;
use App\Support\Groups\Applications;
use App\Support\Groups\EventAdmissions;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Kinds of place that only members may take, and the offer to ask to join made on a public event. */
class GroupMembersOnlyPlacesTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $member;

    private User $olly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public']);
        $this->owner = $this->person('Olive Owner', 'owner');
        $this->member = $this->person('Mem Member', 'member');
        $this->olly = $this->person('Olly Outsider', null);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $name, ?string $role): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** @param  list<array<string, mixed>>  $kinds */
    private function event(array $kinds): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'place' => 'Trailhead',
            'audience' => 'public', 'guest_limit' => 2, 'admissions' => $kinds,
        ]);
    }

    private function kind(Event $event, string $name): string
    {
        return collect($event->settings->admissions)->firstWhere('name', $name)['id'];
    }

    private function say(User $user, Event $event, array $more = [])
    {
        return $this->actingAs($user)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'going', ...$more]);
    }

    private function mixed(): Event
    {
        return $this->event([['name' => 'Member', 'capacity' => 5, 'members_only' => true], ['name' => 'Public', 'capacity' => 5]]);
    }

    public function test_the_choice_is_kept_and_a_kind_written_without_it_is_for_anyone(): void
    {
        $event = $this->mixed();

        $this->assertTrue(EventAdmissions::membersOnly($event, $this->kind($event, 'Member')));
        $this->assertFalse(EventAdmissions::membersOnly($event, $this->kind($event, 'Public')));
        $old = Event::find($event->id);
        $old->settings->update(['admissions' => [['id' => 'abc123', 'name' => 'Adult', 'capacity' => null]]]);
        $this->assertFalse(EventAdmissions::membersOnly($old->fresh(), 'abc123'));
    }

    public function test_a_leader_sets_it_on_the_event_form_and_it_comes_back_to_the_form(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', [
            'title' => 'Hike', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group',
            'admissions' => [['name' => 'Member', 'capacity' => 3, 'members_only' => true]],
        ])->assertSessionHasNoErrors();
        $event = $this->group->events()->latest('id')->firstOrFail();

        $this->assertTrue($event->settings->admissions[0]['members_only']);
        $this->assertTrue(GroupEvents::formValues($event)['admissions'][0]['members_only']);
    }

    public function test_a_member_takes_a_place_for_members_and_a_person_outside_cannot(): void
    {
        $event = $this->mixed();

        $this->say($this->member, $event, ['admission' => $this->kind($event, 'Member')])->assertSessionHasNoErrors();
        $this->assertSame('going', $event->responses()->where('user_id', $this->member->id)->value('answer'));

        $this->say($this->olly, $event, ['admission' => $this->kind($event, 'Member')])->assertSessionHasErrors('admission');
        $this->assertSame(0, $event->responses()->where('user_id', $this->olly->id)->count());
        $this->say($this->olly, $event, ['admission' => $this->kind($event, 'Public')])->assertSessionHasNoErrors();
        $this->assertSame('going', $event->responses()->where('user_id', $this->olly->id)->value('answer'));
    }

    public function test_a_person_outside_is_shown_only_the_kinds_open_to_them_and_a_member_is_shown_all(): void
    {
        $event = $this->mixed();

        $this->actingAs($this->olly)->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn (Assert $page) => $page
            ->has('answering.rsvp.admissions', 1)->where('answering.rsvp.admissions.0.name', 'Public')->where('answering.rsvp.noPlaceForYou', false));
        $this->actingAs($this->member)->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn (Assert $page) => $page
            ->has('rsvp.admissions', 2)->where('rsvp.admissions.0.membersOnly', true));
    }

    public function test_a_guest_cannot_take_a_place_for_members_by_choice_or_by_taking_the_members_own_kind(): void
    {
        $event = $this->mixed();
        $members = $this->kind($event, 'Member');
        $public = $this->kind($event, 'Public');

        $this->say($this->member, $event, ['admission' => $members, 'guests' => ['Guest'], 'guest_admissions' => [$members]])->assertSessionHasErrors('guest_admissions.0');
        $this->say($this->member, $event, ['admission' => $members, 'guests' => ['Guest'], 'guest_admissions' => ['']])->assertSessionHasErrors('guest_admissions.0');
        $this->say($this->member, $event, ['admission' => $members, 'guests' => ['Guest'], 'guest_admissions' => [$public]])->assertSessionHasNoErrors();

        $mine = $event->responses()->where('user_id', $this->member->id)->firstOrFail();
        $this->assertSame([$public], $mine->guest_admissions);
        $this->assertSame([$members => 1, $public => 1], $mine->needs());
    }

    public function test_where_every_kind_is_for_members_a_person_outside_has_no_place_and_is_offered_to_ask(): void
    {
        $event = $this->event([['name' => 'Member', 'capacity' => 5, 'members_only' => true]]);
        $this->group->update(['admission' => 'approval']);
        $path = "/groups/walkers/events/{$event->uuid}";

        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('answering.rsvp.noPlaceForYou', true)->where('answering.rsvp.canAnswer', false)
            ->where('answering.join', 'ask'));
        $this->say($this->olly, $event, ['admission' => $this->kind($event, 'Member')])->assertSessionHasErrors('admission');
        $this->actingAs($this->member)->get($path)->assertInertia(fn (Assert $page) => $page->where('rsvp.canAnswer', true)->missing('answering'));
    }

    public function test_someone_who_said_they_are_coming_is_offered_to_ask_to_join_and_later_to_see_the_request(): void
    {
        $event = $this->event([]);
        $this->group->update(['admission' => 'approval']);
        $path = "/groups/walkers/events/{$event->uuid}";

        // Not before they have answered.
        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page->where('answering.join', null));
        $this->say($this->olly, $event)->assertSessionHasNoErrors();
        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page->where('answering.join', 'ask'));

        $this->actingAs($this->olly)->post('/groups/walkers/apply', ['rules_agreed' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, GroupApplication::where('user_id', $this->olly->id)->count());
        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page->where('answering.join', 'asked'));
    }

    public function test_nothing_is_offered_where_the_group_takes_no_requests_or_has_paused(): void
    {
        $event = $this->event([]);
        $path = "/groups/walkers/events/{$event->uuid}";
        $this->say($this->olly, $event);

        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page->where('answering.join', null));
        $this->group->update(['admission' => 'approval', 'joins_paused_at' => now()]);
        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page->where('answering.join', null));
        $this->group->update(['joins_paused_at' => null]);
        $this->group->memberships()->create(['user_id' => $this->olly->id, 'role' => 'member', 'status' => 'banned', 'joined_at' => now()]);
        $this->assertFalse(Applications::maysApply($this->group->fresh(), $this->olly));
    }

    public function test_joining_by_request_does_not_put_anyone_on_an_event_list(): void
    {
        $event = $this->event([]);
        $this->group->update(['admission' => 'approval']);
        $this->actingAs($this->olly)->post('/groups/walkers/apply', ['rules_agreed' => true])->assertSessionHasNoErrors();

        $this->assertSame(0, $event->responses()->count());
    }
}
