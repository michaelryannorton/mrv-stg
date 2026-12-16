<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\EventResponses;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** What happens when a place opens: moved up, offered for a time, or let in by a leader; and the order of the line. */
class GroupWaitlistTest extends TestCase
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

    private function event(string $mode, array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', [
            'title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'capacity' => 1,
            'waitlist_mode' => $mode, 'offer_hours' => 24, ...$changes,
        ])->assertSessionHasNoErrors();

        return $this->group->events()->orderBy('id', 'desc')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function say(Event $event, User $user, string $answer = 'going'): void
    {
        $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => $answer])->assertSessionHasNoErrors();
    }

    private function answerOf(Event $event, User $user): ?string
    {
        return $event->responses()->where('user_id', $user->id)->value('answer');
    }

    private function line(Event $event): array
    {
        return $event->responses()->where('answer', 'waitlisted')->orderBy('waitlisted_at')->orderBy('id')->pluck('user_id')->all();
    }

    /** Ana holds the place, Ben and Cy wait in that order. */
    private function fullEvent(string $mode, array $changes = []): Event
    {
        $event = $this->event($mode, $changes);
        $this->say($event, $this->ana);
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        $this->say($event, $this->ben);
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        $this->say($event, $this->cy);

        return $event;
    }

    public function test_the_next_person_is_offered_the_place_and_it_is_held_for_them(): void
    {
        $event = $this->fullEvent('offer');
        $this->say($event, $this->ana, 'declined');

        $ben = $event->responses()->where('user_id', $this->ben->id)->firstOrFail();
        $this->assertSame('waitlisted', $ben->answer);
        $this->assertNotNull($ben->offered_at);
        $this->assertTrue(GroupNotice::where('event_id', $event->id)->where('user_id', $this->ben->id)->where('kind', 'offered')->exists());
        $this->assertNull($event->responses()->where('user_id', $this->cy->id)->value('offered_at'));
        $this->assertNotNull($this->actingAs($this->ben)->get($this->url($event))->viewData('page')['props']['rsvp']['offer']);

        // The place is held: someone new who says Going joins the line instead.
        $dee = $this->person();
        $this->group->appoint($dee, 'member');
        $this->say($event, $dee);
        $this->assertSame('waitlisted', $this->answerOf($event, $dee));

        $this->actingAs($this->cy)->post($this->url($event, '/offer'))->assertSessionHas('error');
        $this->actingAs($this->ben)->post($this->url($event, '/offer'))->assertSessionHas('success');
        $this->assertSame('going', $this->answerOf($event, $this->ben));
        $this->assertNull($ben->refresh()->offered_at);
    }

    public function test_an_offer_not_taken_in_time_goes_to_the_next_person_and_the_first_comes_off_the_line(): void
    {
        $event = $this->fullEvent('offer');
        $this->say($event, $this->ana, 'declined');

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addHours(23));
        $this->assertSame(0, EventResponses::expireOffers());
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addHours(2));
        $this->assertSame(1, EventResponses::expireOffers());

        $this->assertSame('declined', $this->answerOf($event, $this->ben));
        $this->assertTrue(GroupNotice::where('user_id', $this->ben->id)->where('kind', 'offer_lapsed')->exists());
        $this->assertNotNull($event->responses()->where('user_id', $this->cy->id)->value('offered_at'));
        $this->actingAs($this->ben)->post($this->url($event, '/offer'))->assertSessionHas('error');
    }

    public function test_an_offer_late_in_the_day_is_held_no_longer_than_the_start_and_leaving_it_passes_it_on(): void
    {
        $event = $this->fullEvent('offer', ['offer_hours' => 168]);
        $this->say($event, $this->ana, 'declined');
        $until = $event->responses()->where('user_id', $this->ben->id)->value('offer_expires_at');
        $this->assertTrue(CarbonImmutable::parse($until)->lte($event->start_at));

        $this->say($event, $this->ben, 'declined');
        $this->assertSame('declined', $this->answerOf($event, $this->ben));
        $this->assertNotNull($event->responses()->where('user_id', $this->cy->id)->value('offered_at'));
    }

    public function test_going_back_to_moving_people_up_ends_offers_and_moves_the_person(): void
    {
        $event = $this->fullEvent('offer');
        $this->say($event, $this->ana, 'declined');

        $this->actingAs($this->owner)->put($this->url($event), [
            'title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'capacity' => 1, 'waitlist_mode' => 'auto',
        ])->assertSessionHasNoErrors();
        $this->assertSame('going', $this->answerOf($event, $this->ben));
        $this->assertSame('waitlisted', $this->answerOf($event, $this->cy));
        $this->assertSame(0, $event->responses()->whereNotNull('offered_at')->count());
    }

    public function test_where_a_leader_chooses_nobody_is_moved_and_a_leader_lets_people_in(): void
    {
        $event = $this->fullEvent('manual');
        $this->say($event, $this->ana, 'declined');
        $this->assertSame([$this->ben->id, $this->cy->id], $this->line($event));
        $this->assertFalse(GroupNotice::where('kind', 'moved_up')->exists());

        $cy = $event->responses()->where('user_id', $this->cy->id)->firstOrFail();
        $this->actingAs($this->ben)->post($this->url($event, "/responses/{$cy->id}/admit"))->assertForbidden();
        $this->actingAs($this->owner)->post($this->url($event, "/responses/{$cy->id}/admit"))->assertSessionHas('success');
        $this->assertSame('going', $this->answerOf($event, $this->cy));
        $this->assertTrue(GroupNotice::where('user_id', $this->cy->id)->where('kind', 'moved_up')->exists());

        $ben = $event->responses()->where('user_id', $this->ben->id)->firstOrFail();
        $this->actingAs($this->owner)->post($this->url($event, "/responses/{$ben->id}/admit"))->assertSessionHas('error');
        $this->assertSame('waitlisted', $this->answerOf($event, $this->ben));
    }

    public function test_a_leader_changes_the_order_of_the_line(): void
    {
        $event = $this->fullEvent('manual');
        $dee = $this->person();
        $this->group->appoint($dee, 'member');
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        $this->say($event, $dee);
        $this->assertSame([$this->ben->id, $this->cy->id, $dee->id], $this->line($event));

        $row = fn (User $user) => $event->responses()->where('user_id', $user->id)->firstOrFail()->id;
        $this->actingAs($this->owner)->post($this->url($event, '/responses/'.$row($dee).'/move'), ['move' => 'top'])->assertSessionHas('success');
        $this->assertSame([$dee->id, $this->ben->id, $this->cy->id], $this->line($event));
        $this->actingAs($this->owner)->post($this->url($event, '/responses/'.$row($dee).'/move'), ['move' => 'down']);
        $this->assertSame([$this->ben->id, $dee->id, $this->cy->id], $this->line($event));
        $this->actingAs($this->owner)->post($this->url($event, '/responses/'.$row($this->cy).'/move'), ['move' => 'up']);
        $this->assertSame([$this->ben->id, $this->cy->id, $dee->id], $this->line($event));

        $this->actingAs($this->ben)->post($this->url($event, '/responses/'.$row($dee).'/move'), ['move' => 'top'])->assertForbidden();
        $this->actingAs($this->owner)->post($this->url($event, '/responses/'.$row($dee).'/move'), ['move' => 'sideways'])->assertSessionHasErrors('move');

        // Moving people up on its own follows the new order.
        $this->actingAs($this->owner)->post($this->url($event, '/responses/'.$row($dee).'/move'), ['move' => 'top']);
        $this->say($event, $this->ana, 'declined');
        $this->actingAs($this->owner)->put($this->url($event), [
            'title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'capacity' => 1, 'waitlist_mode' => 'auto',
        ]);
        $this->assertSame('going', $this->answerOf($event, $dee));
    }

    public function test_the_mode_and_hours_are_checked(): void
    {
        $base = ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'capacity' => 1];
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'waitlist_mode' => 'lottery'])->assertSessionHasErrors('waitlist_mode');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'waitlist_mode' => 'offer', 'offer_hours' => 0])->assertSessionHasErrors('offer_hours');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'waitlist_mode' => 'offer', 'offer_hours' => 169])->assertSessionHasErrors('offer_hours');
    }
}
