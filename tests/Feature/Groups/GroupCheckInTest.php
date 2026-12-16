<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventGuest;
use App\Models\EventGuestCheckin;
use App\Models\User;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Marking yourself present, checking guests in one by one, everyone at once, people at the door, and who did not come. */
class GroupCheckInTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    private User $cy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben, $this->cy] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        foreach ([$this->ana, $this->ben, $this->cy] as $member) {
            $this->group->appoint($member, 'member');
        }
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
        $this->actingAs($this->owner)->post('/groups/walkers/events', ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'guest_limit' => 2, ...$changes])
            ->assertSessionHasNoErrors();

        return $this->group->events()->orderBy('id', 'desc')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function go(Event $event, User $user, array $guests = []): void
    {
        $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => 'going', 'guests' => $guests])->assertSessionHasNoErrors();
    }

    public function test_a_member_going_marks_themselves_present_only_where_the_event_allows_and_around_the_event(): void
    {
        $off = $this->event();
        $on = $this->event(['self_check_in' => true, 'title' => 'Walk']);
        foreach ([$off, $on] as $event) {
            $this->go($event, $this->ana);
        }
        $this->actingAs($this->ben)->post($this->url($on, '/response'), ['answer' => 'interested']);

        CarbonImmutable::setTestNow('2026-12-18 16:00:00'); // an hour before 9:00 Pacific
        $this->assertNull($this->actingAs($this->ana)->get($this->url($off))->viewData('page')['props']['rsvp']['selfCheckIn']);
        $this->assertSame(['done' => false], $this->actingAs($this->ana)->get($this->url($on))->viewData('page')['props']['rsvp']['selfCheckIn']);

        $this->actingAs($this->ana)->post($this->url($off, '/check-in/self'))->assertSessionHas('error');
        $this->actingAs($this->ben)->post($this->url($on, '/check-in/self'))->assertSessionHas('error');
        $this->actingAs($this->ana)->post($this->url($on, '/check-in/self'))->assertSessionHas('success');
        $this->assertSame(1, EventCheckin::count());
        $this->assertNull(EventCheckin::firstOrFail()->checked_by);
        $this->assertSame(['done' => true], $this->actingAs($this->ana)->get($this->url($on))->viewData('page')['props']['rsvp']['selfCheckIn']);

        CarbonImmutable::setTestNow('2026-12-10 12:00:00');
        $early = $this->event(['self_check_in' => true, 'title' => 'Later', 'date' => '2026-12-30']);
        $this->go($early, $this->cy);
        $this->actingAs($this->cy)->post($this->url($early, '/check-in/self'))->assertSessionHas('error');
    }

    public function test_guests_are_checked_in_one_by_one_when_the_event_asks_for_it(): void
    {
        $event = $this->event(['guest_check_in' => true]);
        $this->go($event, $this->ana, ['Sam', 'Tia']);
        CarbonImmutable::setTestNow('2026-12-18 16:30:00');

        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'guest' => 1, 'present' => true])->assertRedirect();
        $this->assertSame([1], EventGuestCheckin::pluck('position')->all());
        $people = $this->actingAs($this->owner)->get($this->url($event, '/check-in'))->viewData('page')['props']['people'];
        $ana = collect($people)->firstWhere('id', $this->ana->id);
        $this->assertSame([1], $ana['guestsHere']);
        $this->assertFalse($ana['present'], 'the member is not changed by checking a guest');

        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'guest' => 5, 'present' => true])->assertNotFound();
        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'guest' => 1, 'present' => false]);
        $this->assertSame(0, EventGuestCheckin::count());

        $plain = $this->event(['title' => 'Plain']);
        $this->go($plain, $this->ben, ['Joe']);
        $this->actingAs($this->owner)->post($this->url($plain, '/check-in'), ['person' => $this->ben->id, 'guest' => 0, 'present' => true])->assertNotFound();
    }

    public function test_one_button_marks_everyone_going_and_those_added_and_keeps_earlier_records(): void
    {
        $event = $this->event(['guest_check_in' => true]);
        $this->go($event, $this->ana, ['Sam']);
        $this->go($event, $this->ben);
        $this->actingAs($this->cy)->post($this->url($event, '/response'), ['answer' => 'interested']);
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Joe Added']);
        CarbonImmutable::setTestNow('2026-12-18 16:30:00');
        EventCheckin::create(['event_id' => $event->id, 'user_id' => $this->ana->id, 'checked_by' => $this->owner->id]);

        $this->actingAs($this->owner)->post($this->url($event, '/check-in/all'))->assertSessionHas('success');

        $this->assertEqualsCanonicalizing([$this->ana->id, $this->ben->id], EventCheckin::pluck('user_id')->all());
        $this->assertSame($this->owner->id, EventCheckin::where('user_id', $this->ana->id)->value('checked_by'));
        $this->assertSame(1, EventGuestCheckin::count());
        $this->assertNotNull(EventGuest::firstOrFail()->checked_in_at);
        $this->assertFalse(EventCheckin::where('user_id', $this->cy->id)->exists(), 'someone only interested is not marked');
        $this->actingAs($this->ben)->post($this->url($event, '/check-in/all'))->assertForbidden();
    }

    public function test_someone_at_the_door_is_added_and_marked_even_when_the_event_is_full(): void
    {
        $event = $this->event(['capacity' => 1]);
        $this->go($event, $this->ana);
        CarbonImmutable::setTestNow('2026-12-18 16:30:00');

        $this->actingAs($this->owner)->post($this->url($event, '/check-in/walk-in'), ['name' => 'Drop In'])->assertSessionHas('success');
        $guest = EventGuest::firstOrFail();
        $this->assertTrue($guest->walk_in);
        $this->assertNotNull($guest->checked_in_at);
        $this->assertSame($this->owner->id, $guest->checked_by);
        $page = $this->actingAs($this->owner)->get($this->url($event, '/check-in'))->viewData('page')['props'];
        $this->assertSame([['id' => $guest->id, 'name' => 'Drop In', 'walkIn' => true, 'present' => true]], $page['added']);

        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['added' => $guest->id, 'present' => false]);
        $this->assertNull($guest->refresh()->checked_in_at);
        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['added' => 99999, 'present' => true])->assertNotFound();
        $this->actingAs($this->cy)->post($this->url($event, '/check-in/walk-in'), ['name' => 'Nope'])->assertForbidden();
    }

    public function test_after_the_event_those_who_run_it_see_who_did_not_come_once_anyone_was_recorded(): void
    {
        $event = $this->event();
        $this->go($event, $this->ana);
        $this->go($event, $this->ben);
        CarbonImmutable::setTestNow('2026-12-18 19:00:00'); // after the 9:00 start, with check-in still open

        $this->assertNull($this->actingAs($this->owner)->get($this->url($event, '/check-in'))->viewData('page')['props']['summary'], 'nobody recorded yet');
        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'present' => true]);
        $this->actingAs($this->owner)->post($this->url($event, '/check-in/walk-in'), ['name' => 'Door']);

        $summary = $this->actingAs($this->owner)->get($this->url($event, '/check-in'))->viewData('page')['props']['summary'];
        $this->assertSame(['present' => 2, 'going' => 2, 'walkIns' => 1, 'absent' => [$this->ben->name]], $summary);
    }
}
