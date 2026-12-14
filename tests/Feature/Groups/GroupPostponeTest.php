<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupEventTemplate;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GroupPostponeTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true, 'groups.mail_daily_limit' => 100, 'groups.mail_per_run' => 50]);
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

    private function answer(Event $event, User $user, string $choice = 'going')
    {
        return $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => $choice]);
    }

    private function change(Event $event, array $changes = [])
    {
        return $this->actingAs($this->owner)->put($this->url($event), $this->values($changes))->assertSessionHasNoErrors();
    }

    private function outcomes(string $kind): array
    {
        return GroupNotice::where('kind', $kind)->orderBy('id')->pluck('outcome')->all();
    }

    private function listed(string $which): array
    {
        $props = $this->actingAs($this->ana)->get('/groups/walkers')->assertOk()->viewData('page')['props'];

        return array_column($props['events'][$which], 'title');
    }

    public function test_a_postponed_event_keeps_its_answers_and_stays_with_what_is_coming(): void
    {
        $event = $this->event(['audience' => 'public']);
        $this->answer($event, $this->ana);
        $this->actingAs($this->ana)->post($this->url($event, '/postpone'))->assertForbidden();
        $this->actingAs($this->owner)->post($this->url($event, '/postpone'))->assertRedirect();

        $this->assertNull(Event::whereKey($event->id)->first());
        $this->assertSame('going', $event->responses()->value('answer'));
        $this->answer($event, $this->ana, 'declined')->assertSessionHas('error');
        GroupNotices::send();
        $this->assertSame(['sent'], $this->outcomes('postponed'));

        // Past the old date it is still coming, and changing something else leaves it postponed.
        CarbonImmutable::setTestNow('2026-12-30 12:00:00');
        $this->assertSame(['Coffee'], $this->listed('upcoming'));
        $this->assertSame([], $this->listed('past'));
        $this->change($event, ['title' => 'Coffee and cake']);
        $this->assertSame('postponed', $event->refresh()->status);

        $this->change($event, ['title' => 'Coffee and cake', 'date' => '2027-01-08']);
        $this->assertSame('scheduled', $event->refresh()->status);
        $this->assertNull($event->settings->postponed_at);
        GroupNotices::send();
        $this->assertSame(['sent'], $this->outcomes('rescheduled'));
        $this->assertSame([], $this->outcomes('changed'));
    }

    public function test_quick_rescheduling_drops_the_news_of_the_postponement(): void
    {
        $event = $this->event();
        $this->answer($event, $this->ana);
        $this->actingAs($this->owner)->post($this->url($event, '/postpone'));
        $this->change($event, ['date' => '2026-12-20']);

        $this->assertSame(['skipped'], $this->outcomes('postponed'));
        $this->assertSame([null], $this->outcomes('rescheduled'));
    }

    public function test_a_postponed_event_can_be_cancelled_and_put_back_as_postponed(): void
    {
        $event = $this->event();
        $this->answer($event, $this->ana);
        $this->actingAs($this->owner)->post($this->url($event, '/postpone'));
        CarbonImmutable::setTestNow('2026-12-30 12:00:00');

        $this->actingAs($this->owner)->post($this->url($event, '/cancel'))->assertRedirect();
        $this->assertSame('cancelled', $event->refresh()->status);
        GroupNotices::send();
        $this->assertSame(['sent'], $this->outcomes('cancelled'));

        $this->actingAs($this->owner)->delete($this->url($event, '/cancel'))->assertRedirect();
        $this->assertSame('postponed', $event->refresh()->status);
    }

    public function test_one_answer_covers_every_day_and_changes_still_go_out_while_it_runs(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['days' => 3]))->assertSessionHasErrors('end_time');
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['days' => 15, 'end_time' => '12:00']))->assertSessionHasErrors('days');

        $event = $this->event(['days' => 3, 'end_time' => '08:00']);
        // 2026-12-20 08:00 Pacific, two days after the start, at an hour earlier than the start.
        $this->assertSame('2026-12-20 16:00:00', $event->end_at->utc()->toDateTimeString());
        $this->answer($event, $this->ana);
        $this->assertSame(1, $event->responses()->count());
        $form = $this->actingAs($this->owner)->get($this->url($event, '/edit'))->viewData('page')['props']['event'];
        $this->assertSame(['3', '08:00'], [$form['days'], $form['end_time']]);

        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->assertSame(['Coffee'], $this->listed('upcoming'));
        $this->actingAs($this->owner)->post($this->url($event, '/cancel'));
        GroupNotices::send();
        $this->assertSame(['sent'], $this->outcomes('cancelled'));
    }

    public function test_a_repeating_event_keeps_its_length_and_leaves_a_postponed_date_alone(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['days' => 7, 'end_time' => '12:00', 'repeat' => 'weekly']))
            ->assertSessionHasErrors('days');
        $series = $this->event(['days' => 2, 'end_time' => '12:00', 'repeat' => 'weekly'])->group_series_id;
        $date = fn (int $index) => $this->group->events()->where('group_series_id', $series)->orderBy('series_index')->skip($index)->firstOrFail();
        $this->assertSame('2026-12-26 20:00:00', $date(1)->end_at->utc()->toDateTimeString());

        $this->answer($date(1), $this->ana);
        $this->actingAs($this->owner)->post($this->url($date(1), '/postpone'));
        $this->change($date(0), ['days' => 2, 'end_time' => '13:00', 'scope' => 'following', 'title' => 'Walk']);
        $this->assertSame(['postponed', 'Coffee'], [$date(1)->status, $date(1)->title]);
        $this->assertSame('Walk', $date(2)->title);

        $this->actingAs($this->owner)->post($this->url($date(0), '/end-series'));
        $this->assertSame('cancelled', $date(1)->status);
    }

    public function test_a_leader_saves_a_template_and_starts_an_event_from_it(): void
    {
        $event = $this->event(['title' => 'Monthly walk', 'place' => 'Park', 'address' => '1 Open Road', 'days' => 2, 'end_time' => '10:00',
            'capacity' => 12, 'guest_limit' => 1, 'approval' => true, 'access' => ['step_free' => 'yes']]);
        $this->actingAs($this->ana)->post($this->url($event, '/template'), ['name' => 'Walk'])->assertForbidden();
        $this->actingAs($this->owner)->post($this->url($event, '/template'), ['name' => 'Walk'])->assertSessionHas('success');
        $this->actingAs($this->owner)->post($this->url($event, '/template'), ['name' => 'Walk'])->assertSessionHas('success');
        $template = GroupEventTemplate::sole();

        $props = $this->actingAs($this->owner)->get("/groups/walkers/events/new?template={$template->id}")->assertOk()->viewData('page')['props'];
        $copy = $props['copy'];
        $this->assertSame(['Monthly walk', '', '2', '12', '1', true], [
            $copy['title'], $copy['date'], $copy['days'], $copy['capacity'], $copy['guest_limit'], $copy['approval'],
        ]);
        $this->assertSame('yes', $copy['access']['step_free']);
        $this->assertSame([['id' => $template->id, 'name' => 'Walk']], $props['templates']);

        $this->group->update(['members_can_schedule' => true]);
        $this->actingAs($this->ana)->get("/groups/walkers/events/new?template={$template->id}")->assertForbidden();
        $this->assertSame([], $this->actingAs($this->ana)->get('/groups/walkers/events/new')->viewData('page')['props']['templates']);

        $this->actingAs($this->owner)->delete("/groups/walkers/templates/{$template->id}")->assertRedirect();
        $this->assertSame(0, GroupEventTemplate::count());
    }

    public function test_a_copy_does_not_show_an_address_the_person_was_not_told(): void
    {
        $this->group->update(['members_can_schedule' => true]);
        $event = $this->event(['place' => 'A home', 'address' => '2 Private Lane', 'join_url' => 'https://meet.example.org/x', 'hide_location' => true]);

        $copy = fn () => $this->actingAs($this->ana)->get("/groups/walkers/events/new?from={$event->uuid}")->assertOk()->viewData('page')['props']['copy'];
        $this->assertSame(['', ''], [$copy()['address'], $copy()['join_url']]);
        $this->answer($event, $this->ana);
        $this->assertSame('2 Private Lane', $copy()['address']);
    }
}
