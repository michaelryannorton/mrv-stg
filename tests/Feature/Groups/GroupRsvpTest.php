<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\Blocks;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupRsvpTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    /** @var array<int, User> */
    private array $members;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('Owner');
        $this->group->appoint($this->owner, 'owner');
        $this->members = [];
        foreach (['Ana', 'Ben', 'Cal', 'Dee'] as $name) {
            $this->members[] = $member = $this->person($name);
            $this->group->appoint($member, 'member');
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $name, string $role = 'resident'): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function event(array $changes = []): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'place' => 'Trailhead',
            'address' => '123 Example Road', 'join_url' => 'https://meet.example.org/walk', 'audience' => 'group', ...$changes,
        ]);
    }

    private function change(Event $event, array $changes): void
    {
        $this->actingAs($this->owner)
            ->put("/groups/walkers/events/{$event->uuid}", [...GroupEvents::formValues($event->fresh()), ...$changes])
            ->assertSessionHasNoErrors();
    }

    private function answer(User $user, Event $event, string $answer = 'going', bool $hide = false): void
    {
        $this->actingAs($user)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => $answer, 'hide_name' => $hide])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    private function answerOf(User $user, Event $event): ?string
    {
        return EventResponse::where('event_id', $event->id)->where('user_id', $user->id)->value('answer');
    }

    /** @return array<string, mixed> the page as this person gets it */
    private function page(User $user, Event $event): array
    {
        return $this->actingAs($user)->get("/groups/walkers/events/{$event->uuid}")->assertOk()->viewData('page')['props'];
    }

    public function test_a_member_answers_and_may_change_their_mind(): void
    {
        [$ana, $ben] = $this->members;
        $event = $this->event();

        $this->answer($ana, $event);
        $this->assertSame('going', $this->answerOf($ana, $event));
        $this->assertSame(['Ana'], $this->page($ben, $event)['rsvp']['names']);
        $this->actingAs($ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('events.upcoming.0.mine', 'going'));

        $this->answer($ana, $event, 'declined');
        $this->assertSame('declined', $this->answerOf($ana, $event));
        $this->assertSame(1, EventResponse::count());
    }

    public function test_only_members_answer_and_only_while_the_event_is_open(): void
    {
        [$ana] = $this->members;
        $event = $this->event();
        $address = "/groups/walkers/events/{$event->uuid}/response";

        $this->actingAs($this->person('Staff', 'administrator'))->post($address, ['answer' => 'going'])->assertForbidden();
        $this->actingAs($this->person('Stranger'))->post($address, ['answer' => 'going'])->assertNotFound();
        $this->actingAs($ana)->post($address, ['answer' => 'waitlisted'])->assertSessionHasErrors('answer');

        $event->update(['status' => 'cancelled']);
        $this->answer($ana, $event);
        $event->update(['status' => 'scheduled', 'start_at' => '2026-12-14 11:00:00']);
        $this->answer($ana, $event);
        $this->assertSame(0, EventResponse::count());
        $this->assertFalse($this->page($ana, $event)['rsvp']['canAnswer']);
    }

    public function test_a_full_event_has_a_waitlist_that_moves_up_in_order(): void
    {
        [$ana, $ben, $cal, $dee] = $this->members;
        $event = $this->event(['capacity' => 2]);
        foreach ([$ana, $ben, $cal, $dee] as $member) {
            $this->answer($member, $event);
        }

        $this->assertSame(['going', 'going', 'waitlisted', 'waitlisted'], array_map(fn (User $u) => $this->answerOf($u, $event), $this->members));
        $this->assertSame(1, $this->page($cal, $event)['rsvp']['waitlistPlace']);
        // Saying it again neither jumps the queue nor loses the place in it.
        $this->answer($cal, $event);
        $this->assertSame(1, $this->page($cal, $event)['rsvp']['waitlistPlace']);

        $this->answer($ana, $event, 'declined');
        $this->assertSame('going', $this->answerOf($cal, $event));
        $this->assertSame('waitlisted', $this->answerOf($dee, $event));
    }

    public function test_raising_the_limit_lets_people_in_and_lowering_it_removes_nobody(): void
    {
        [$ana, $ben, $cal] = $this->members;
        $event = $this->event(['capacity' => 1]);
        foreach ([$ana, $ben, $cal] as $member) {
            $this->answer($member, $event);
        }

        $this->change($event, ['capacity' => '2']);
        $this->assertSame('going', $this->answerOf($ben, $event));
        $this->assertSame('waitlisted', $this->answerOf($cal, $event));

        $this->change($event, ['capacity' => '1']);
        $this->assertSame('going', $this->answerOf($ben, $event));

        $this->change($event, ['capacity' => '']);
        $this->assertSame('going', $this->answerOf($cal, $event));
    }

    public function test_leaving_the_group_or_the_site_frees_the_place(): void
    {
        [$ana, $ben, $cal] = $this->members;
        $event = $this->event(['capacity' => 1]);
        foreach ([$ana, $ben, $cal] as $member) {
            $this->answer($member, $event);
        }

        $this->actingAs($ana)->post('/groups/walkers/leave')->assertRedirect();
        $this->assertNull($this->answerOf($ana, $event));
        $this->assertSame('going', $this->answerOf($ben, $event));

        app(AccountRemoval::class)->remove($ben);
        $this->assertSame('going', $this->answerOf($cal, $event));
        $this->assertSame(1, EventResponse::count());
    }

    public function test_what_someone_said_about_a_past_event_stays_when_they_leave(): void
    {
        [$ana] = $this->members;
        $event = $this->event();
        $this->answer($ana, $event);
        $event->update(['start_at' => '2026-12-01 17:00:00']);

        $this->actingAs($ana)->post('/groups/walkers/leave')->assertRedirect();

        $this->assertSame('going', $this->answerOf($ana, $event));
    }

    public function test_who_sees_the_names(): void
    {
        [$ana, $ben, $cal] = $this->members;
        $event = $this->event(['capacity' => 10]);
        $this->answer($ana, $event);
        $this->answer($ben, $event, 'going', true);
        $this->answer($cal, $event, 'declined');

        $member = $this->page($cal, $event)['rsvp'];
        $this->assertSame(['Ana'], $member['names']);
        $this->assertSame(2, $member['goingCount']);
        $this->assertNull($member['roster']);
        // A person sees their own name even when they hid it.
        $this->assertSame(['Ana', 'Ben'], $this->page($ben, $event)['rsvp']['names']);

        $leader = $this->page($this->owner, $event)['rsvp'];
        $this->assertSame(['Ana', 'Ben'], array_column($leader['roster']['going'], 'name'));
        $this->assertSame([false, true], array_column($leader['roster']['going'], 'nameHidden'));
        $this->assertSame(['Cal'], array_column($leader['roster']['declined'], 'name'));

        $this->change($event, ['guest_list' => 'count']);
        $member = $this->page($cal, $event)['rsvp'];
        $this->assertNull($member['names']);
        $this->assertSame(2, $member['goingCount']);

        $this->change($event, ['guest_list' => 'leaders']);
        $member = $this->page($cal, $event)['rsvp'];
        $this->assertNull($member['names']);
        $this->assertNull($member['goingCount']);
    }

    public function test_a_group_that_hides_its_member_list_hides_its_guest_lists(): void
    {
        [$ana, $ben] = $this->members;
        $event = $this->event();
        $this->answer($ana, $event);
        $this->group->update(['show_member_list' => false]);

        $this->assertNull($this->page($ben, $event)['rsvp']['names']);
    }

    public function test_people_who_blocked_each_other_are_not_listed_to_each_other(): void
    {
        [$ana, $ben] = $this->members;
        $event = $this->event();
        $this->answer($ana, $event);
        Blocks::add($ben, $ana->id);

        $rsvp = $this->page($ben, $event)['rsvp'];

        $this->assertSame([], $rsvp['names']);
        $this->assertSame(1, $rsvp['goingCount']);
    }

    public function test_a_hidden_address_is_told_to_those_going_and_to_leaders(): void
    {
        [$ana, $ben] = $this->members;
        $event = $this->event(['capacity' => 1, 'hide_location' => true]);

        $before = $this->page($ana, $event)['event'];
        $this->assertNull($before['address']);
        $this->assertNull($before['joinUrl']);
        $this->assertTrue($before['locationHidden']);
        $this->assertSame('Trailhead', $before['place']);
        $this->assertSame('123 Example Road', $this->page($this->owner, $event)['event']['address']);

        $this->answer($ana, $event);
        $this->assertSame('123 Example Road', $this->page($ana, $event)['event']['address']);
        $this->assertSame(route('groups.events.join', ['walkers', $event->uuid]), $this->page($ana, $event)['event']['joinUrl']);
        // On the waitlist is not going.
        $this->answer($ben, $event);
        $this->assertNull($this->page($ben, $event)['event']['address']);
    }

    public function test_a_leader_takes_a_person_off_the_list_and_nobody_else_does(): void
    {
        [$ana, $ben] = $this->members;
        $event = $this->event(['capacity' => 1]);
        $this->answer($ana, $event);
        $this->answer($ben, $event);
        $row = EventResponse::where('user_id', $ana->id)->value('id');
        $address = "/groups/walkers/events/{$event->uuid}/responses/{$row}";

        $this->actingAs($ben)->delete($address)->assertForbidden();
        $other = $this->event(['title' => 'Another']);
        $this->actingAs($this->owner)->delete("/groups/walkers/events/{$other->uuid}/responses/{$row}")->assertNotFound();

        $this->actingAs($this->owner)->delete($address)->assertRedirect();
        $this->assertNull($this->answerOf($ana, $event));
        $this->assertSame('going', $this->answerOf($ben, $event));
        $this->assertSame('rsvp_removed', ModerationLog::latest('id')->value('action'));
    }

    public function test_answers_do_not_reach_the_public_events_page(): void
    {
        config(['app.invite_only' => false]);
        [$ana] = $this->members;
        $event = $this->event(['audience' => 'public']);
        $this->answer($ana, $event);
        auth()->logout();

        $this->get('/events')->assertOk()->assertSee('River walk')->assertDontSee('Ana')->assertDontSee('123 Example Road');
    }
}
