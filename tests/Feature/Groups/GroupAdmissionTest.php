<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventInvite;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GroupAdmissionTest extends TestCase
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

    private function values(array $changes = []): array
    {
        return ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', ...$changes];
    }

    private function event(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return $this->group->events()->orderBy('id', 'desc')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function answer(Event $event, User $user, string $choice = 'going', array $more = [])
    {
        return $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => $choice, ...$more]);
    }

    private function answerOf(Event $event, User $user): ?string
    {
        return $event->responses()->where('user_id', $user->id)->value('answer');
    }

    private function rsvp(Event $event, User $user): array
    {
        return $this->actingAs($user)->get($this->url($event))->assertOk()->viewData('page')['props']['rsvp'];
    }

    private function told(string $kind): array
    {
        return GroupNotice::where('kind', $kind)->orderBy('id')->pluck('user_id')->all();
    }

    private function member(Event $event, User $user): int
    {
        return $this->group->membershipFor($user)->id;
    }

    public function test_guests_take_places_and_only_those_running_the_event_see_their_names(): void
    {
        $event = $this->event(['capacity' => 4, 'guest_limit' => 2]);

        $this->answer($event, $this->ana, more: ['guests' => ['Sam', '']])->assertSessionHasNoErrors();
        $mine = $this->rsvp($event, $this->ana);
        $this->assertSame([3, ['Sam', ''], 2], [$mine['goingCount'], $mine['guests'], $mine['guestLimit']]);

        $other = $this->rsvp($event, $this->ben);
        $this->assertSame(3, $other['goingCount']);
        $this->assertStringNotContainsString('Sam', json_encode($other));
        $this->assertSame(['Sam', ''], $this->rsvp($event, $this->owner)['roster']['going'][0]['guests']);

        $this->answer($event, $this->ben, more: ['guests' => ['a', 'b', 'c']])->assertSessionHasErrors('guests');
        $this->answer($event, $this->ben, more: ['guests' => ['Lee']]);
        $this->assertSame('waitlisted', $this->answerOf($event, $this->ben));
    }

    public function test_guests_are_refused_where_the_event_takes_none(): void
    {
        $event = $this->event();
        $this->answer($event, $this->ana, more: ['guests' => ['Sam']])->assertSessionHasErrors('guests');
        $this->assertNull($this->answerOf($event, $this->ana));
    }

    public function test_the_waitlist_passes_over_a_party_too_big_for_the_space(): void
    {
        $event = $this->event(['capacity' => 3, 'guest_limit' => 2]);
        $this->answer($event, $this->ana, more: ['guests' => ['x', 'y']]);
        $this->answer($event, $this->ben, more: ['guests' => ['z']]);
        $this->answer($event, $this->cy);
        $this->assertSame(['waitlisted', 'waitlisted'], [$this->answerOf($event, $this->ben), $this->answerOf($event, $this->cy)]);

        // Two places open: the pair who waited longest fits them.
        $this->answer($event, $this->ana, more: ['guests' => []]);
        $this->assertSame(['going', 'waitlisted'], [$this->answerOf($event, $this->ben), $this->answerOf($event, $this->cy)]);

        // Bringing more than there is room for changes nothing.
        $this->answer($event, $this->ana, more: ['guests' => ['x']])->assertSessionHas('error');
        $this->assertSame('going', $this->answerOf($event, $this->ana));
        $this->assertSame([], $event->responses()->where('user_id', $this->ana->id)->first()->guests ?? []);
    }

    public function test_a_party_too_big_waits_while_a_smaller_one_moves_up(): void
    {
        $event = $this->event(['capacity' => 2, 'guest_limit' => 1]);
        $this->answer($event, $this->ana);
        $this->answer($event, $this->owner);
        $this->answer($event, $this->ben, more: ['guests' => ['z']]);
        $this->answer($event, $this->cy);

        $this->answer($event, $this->ana, 'declined');
        $this->assertSame(['waitlisted', 'going'], [$this->answerOf($event, $this->ben), $this->answerOf($event, $this->cy)]);
    }

    public function test_approval_puts_people_on_the_list_and_tells_both_sides(): void
    {
        $event = $this->event(['approval' => true, 'hide_location' => true, 'address' => '1 Private Lane']);

        $this->answer($event, $this->ana);
        $this->answer($event, $this->ben);
        $this->assertSame('requested', $this->answerOf($event, $this->ana));
        $this->assertSame([$this->owner->id], $this->told('asks_to_come'));
        $props = $this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props'];
        $this->assertNull($props['event']['address']);
        $this->assertSame(0, $props['rsvp']['goingCount']);

        $rows = $this->rsvp($event, $this->owner)['roster']['requested'];
        $this->actingAs($this->cy)->put($this->url($event, "/responses/{$rows[0]['id']}"), ['approve' => true])->assertForbidden();
        $this->actingAs($this->owner)->put($this->url($event, "/responses/{$rows[0]['id']}"), ['approve' => true])->assertRedirect();
        $this->actingAs($this->owner)->put($this->url($event, "/responses/{$rows[1]['id']}"), ['approve' => false])->assertRedirect();

        $this->assertSame(['going', 'not_approved'], [$this->answerOf($event, $this->ana), $this->answerOf($event, $this->ben)]);
        $this->assertSame([$this->ana->id], $this->told('confirmed'));
        $this->assertSame([$this->ben->id], $this->told('not_approved'));
        $this->assertSame('1 Private Lane', $this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props']['event']['address']);

        // Asking again changes nothing; an approved person who drops out comes back without asking.
        $this->answer($event, $this->ben, 'declined');
        $this->answer($event, $this->ben);
        $this->assertSame('not_approved', $this->answerOf($event, $this->ben));
        $this->answer($event, $this->ana, 'declined');
        $this->answer($event, $this->ana);
        $this->assertSame('going', $this->answerOf($event, $this->ana));
    }

    public function test_turning_approval_off_lets_the_waiting_people_in(): void
    {
        $event = $this->event(['approval' => true, 'capacity' => 1]);
        $this->answer($event, $this->ana);
        CarbonImmutable::setTestNow('2026-12-14 13:00:00');
        $this->answer($event, $this->ben);
        $this->actingAs($this->owner)->put($this->url($event), $this->values(['approval' => false, 'capacity' => 1]))->assertSessionHasNoErrors();

        $this->assertSame(['going', 'waitlisted'], [$this->answerOf($event, $this->ana), $this->answerOf($event, $this->ben)]);
    }

    public function test_sign_up_opens_and_closes_before_the_start(): void
    {
        // The event starts 2026-12-18 09:00 Pacific, which is 17:00 UTC.
        $event = $this->event(['opens_days' => 3, 'closes_hours' => 24, 'guest_limit' => 1]);
        $this->answer($event, $this->ana)->assertSessionHas('error');
        $this->assertSame('before', $this->rsvp($event, $this->ana)['window']);

        CarbonImmutable::setTestNow('2026-12-15 17:00:00');
        $this->answer($event, $this->ana, more: ['guests' => ['Sam']])->assertSessionHas('success');

        CarbonImmutable::setTestNow('2026-12-17 17:00:00');
        $this->assertSame('after', $this->rsvp($event, $this->ana)['window']);
        $this->answer($event, $this->ben)->assertSessionHas('error');
        $this->answer($event, $this->ana, more: ['guests' => []])->assertSessionHas('success');
        $this->answer($event, $this->ana, more: ['guests' => ['Sam']])->assertSessionHas('error');
        $this->answer($event, $this->ana, 'declined')->assertSessionHas('success');
        $this->answer($event, $this->ana)->assertSessionHas('error');
        $this->assertSame('declined', $this->answerOf($event, $this->ana));
    }

    public function test_a_window_that_closes_before_it_opens_is_refused(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['opens_days' => 1, 'closes_hours' => 24]))
            ->assertSessionHasErrors('closes_hours');
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['invite_only' => true, 'audience' => 'public']))
            ->assertSessionHasErrors('audience');
    }

    public function test_an_invitation_only_event_does_not_exist_for_other_members(): void
    {
        $this->group->update(['members_can_schedule' => true]);
        $event = $this->event(['title' => 'Quiet dinner', 'invite_only' => true, 'place' => 'Back room']);
        $this->actingAs($this->owner)->post($this->url($event, '/invites'), ['members' => [$this->member($event, $this->ana)]])->assertSessionHasNoErrors();
        $this->assertSame([$this->ana->id], $this->told('invited'));

        $this->actingAs($this->ana)->get($this->url($event))->assertOk();
        $this->actingAs($this->owner)->get($this->url($event))->assertOk();
        $this->answer($event, $this->ana)->assertSessionHas('success');

        foreach (['', '/calendar'] as $more) {
            $this->actingAs($this->ben)->get($this->url($event, $more))->assertNotFound();
        }
        $this->answer($event, $this->ben)->assertNotFound();
        $this->actingAs($this->ben)->post($this->url($event, '/report'), ['category' => 'spam'])->assertNotFound();
        $this->actingAs($this->ben)->get('/groups/walkers/events/new?from='.$event->uuid)->assertNotFound();

        foreach (['/groups/walkers', '/groups/walkers/events/new'] as $page) {
            $seen = json_encode($this->actingAs($this->ben)->get($page)->assertOk()->viewData('page')['props']);
            $this->assertStringNotContainsString('Quiet dinner', $seen, $page);
            $this->assertStringNotContainsString('Back room', $seen, $page);
        }
        $this->assertStringContainsString('Quiet dinner', json_encode($this->actingAs($this->ana)->get('/groups/walkers')->viewData('page')['props']));
        $this->assertNull(Event::whereKey($event->id)->first());
    }

    public function test_taking_an_invitation_back_removes_the_answer(): void
    {
        $event = $this->event(['invite_only' => true, 'capacity' => 1]);
        $this->actingAs($this->owner)->post($this->url($event, '/invites'), [
            'members' => [$this->member($event, $this->ana), $this->member($event, $this->ben)],
        ]);
        $this->answer($event, $this->ana);
        $this->answer($event, $this->ben);

        $row = EventInvite::where('user_id', $this->ana->id)->firstOrFail();
        $this->actingAs($this->ben)->delete($this->url($event, "/invites/{$row->id}"))->assertForbidden();
        $this->actingAs($this->owner)->delete($this->url($event, "/invites/{$row->id}"))->assertRedirect();

        $this->assertNull($this->answerOf($event, $this->ana));
        $this->assertSame('going', $this->answerOf($event, $this->ben));
        $this->actingAs($this->ana)->get($this->url($event))->assertNotFound();
    }

    public function test_an_event_made_invitation_only_keeps_those_who_had_answered(): void
    {
        $event = $this->event();
        $this->answer($event, $this->ana);
        $this->actingAs($this->owner)->put($this->url($event), $this->values(['invite_only' => true]))->assertSessionHasNoErrors();

        $this->actingAs($this->ana)->get($this->url($event))->assertOk();
        $this->actingAs($this->ben)->get($this->url($event))->assertNotFound();
        $this->assertSame([], $this->told('invited'));
    }

    public function test_an_invitation_to_every_date_covers_the_series_and_goes_when_the_member_leaves(): void
    {
        $series = $this->event(['repeat' => 'weekly', 'invite_only' => true, 'guest_limit' => 1, 'approval' => true])->group_series_id;
        $dates = $this->group->events()->where('group_series_id', $series)->orderBy('series_index')->get();
        $this->actingAs($this->owner)->post($this->url($dates[0], '/invites'), [
            'members' => [$this->member($dates[0], $this->ana)], 'every_date' => true,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->ana)->get($this->url($dates[3]))->assertOk();
        $this->assertSame([true, 1], [$dates[3]->settings->approval, $dates[3]->settings->guest_limit]);

        $this->group->end($this->group->membershipFor($this->ana), 'left');
        $this->assertSame(0, EventInvite::where('user_id', $this->ana->id)->count());
    }

    public function test_the_person_asked_about_hears_and_those_waiting_are_not_messaged_as_coming(): void
    {
        config(['groups.mail_daily_limit' => 100, 'groups.mail_per_run' => 50]);
        $event = $this->event(['approval' => true]);
        $this->answer($event, $this->ana);
        GroupNotices::send();
        $this->assertSame('sent', GroupNotice::where('kind', 'asks_to_come')->value('outcome'));

        $this->actingAs($this->owner)->post($this->url($event, '/message'), ['subject' => 'Bring a chair', 'body' => 'See you']);
        $this->assertSame(0, GroupNotice::where('kind', 'message')->count());
        $this->actingAs($this->owner)->post($this->url($event, '/cancel'));
        $this->assertSame([$this->ana->id], $this->told('cancelled'));
    }
}
