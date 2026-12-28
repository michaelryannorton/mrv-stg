<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupNotice;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupEventMail;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class GroupMailTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben] = [$this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
        $this->group->appoint($this->ben, 'member');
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

    private function answer(User $user, Event $event, string $answer = 'going'): void
    {
        EventResponses::answer($event, $user, $answer, false);
    }

    /** @return list<string> the kinds this person has been sent so far, after one run */
    private function sentTo(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupEventMail::class)->pluck('kind')->all();
    }

    public function test_going_is_confirmed_once(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        $this->answer($this->ana, $event);

        $this->assertSame(['confirmed'], $this->sentTo($this->ana));
        $this->assertSame(['confirmed'], $this->sentTo($this->ana));
        $this->assertSame([], $this->sentTo($this->ben));
    }

    public function test_the_message_gives_the_time_and_place_and_keeps_the_address_and_link_on_the_site(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        GroupNotices::send();

        Notification::assertSentTo($this->ana, GroupEventMail::class, function (GroupEventMail $mail) use ($event) {
            $message = $mail->toMail($this->ana);
            $text = (string) $message->render();
            $this->assertSame('You are going: River walk', $message->subject);
            $this->assertStringContainsString('Saturday, December 19, 2026 9:00 AM', $text);
            $this->assertStringContainsString('Trailhead', $text);
            $this->assertStringNotContainsString('Example Road', $text);
            $this->assertStringNotContainsString('meet.example.org', $text);
            $this->assertStringContainsString($event->uuid, $mail->eventUrl);
            $this->assertStringContainsString('signature=', $mail->settingsUrl);

            return true;
        });
    }

    public function test_a_title_keeps_its_parentheses_in_the_message_but_cannot_make_a_link(): void
    {
        $mail = new GroupEventMail('confirmed', 'Walkers (north)', 'Coffee (bring a mug) [click](https://evil.example/x) <https://evil.example/y>', 'Saturday', null, 'https://example.org/e', 'https://example.org/s');
        $text = (string) $mail->toMail($this->ana)->render();

        $this->assertStringContainsString('Coffee (bring a mug)', $text);
        $this->assertStringContainsString('Walkers (north)', $text);
        $this->assertDoesNotMatchRegularExpression('/href="[^"]*evil\.example/', $text);
    }

    public function test_a_place_opening_is_told_to_the_person_who_moves_up(): void
    {
        $event = $this->event(['capacity' => 1]);
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        $this->assertSame([], $this->sentTo($this->ben));

        $this->answer($this->ana, $event, 'declined');

        $this->assertSame(['moved_up'], $this->sentTo($this->ben));
        // Ana's confirmation had gone before; dropping out sends nothing more.
        $this->assertSame(['confirmed'], $this->sentTo($this->ana));
    }

    public function test_a_change_of_time_or_place_is_told_once_to_those_who_might_come(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event, 'interested');
        $this->answer($this->ben, $event, 'declined');
        $this->answer($this->owner, $event);
        GroupNotices::send();

        $this->change($event, ['title' => 'A better name']);
        $this->assertSame([], $this->sentTo($this->ana));

        $this->change($event, ['start_time' => '10:00']);
        $this->change($event, ['place' => 'Other end']);

        $this->assertSame(['changed'], $this->sentTo($this->ana));
        $this->assertSame([], $this->sentTo($this->ben));
        // The owner made the change.
        $this->assertSame(['confirmed'], $this->sentTo($this->owner));
    }

    public function test_cancelling_and_restoring_are_told_and_a_quick_undo_is_not(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        GroupNotices::send();
        $address = "/groups/walkers/events/{$event->uuid}/cancel";

        $this->actingAs($this->owner)->post($address);
        $this->actingAs($this->owner)->delete($address);
        $this->assertSame(['confirmed'], $this->sentTo($this->ana));

        $this->actingAs($this->owner)->post($address);
        $this->assertSame(['confirmed', 'cancelled'], $this->sentTo($this->ana));
        $this->actingAs($this->owner)->delete($address);
        $this->assertSame(['confirmed', 'cancelled', 'restored'], $this->sentTo($this->ana));
    }

    public function test_an_answered_event_cannot_be_hidden_again_as_a_draft(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);

        $this->actingAs($this->owner)
            ->put("/groups/walkers/events/{$event->uuid}", [...GroupEvents::formValues($event->fresh()), 'draft' => true])
            ->assertSessionHasErrors('draft');
        $this->assertSame('scheduled', $event->fresh()->status);
    }

    public function test_the_day_before_those_going_are_reminded_once_for_each_start_time(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        GroupNotices::send();
        GroupNotices::queueReminders();
        $this->assertSame(['confirmed'], $this->sentTo($this->ana));

        CarbonImmutable::setTestNow('2026-12-18 18:00:00');
        // Answering inside the last day brings a confirmation, not a reminder as well.
        $this->answer($this->ben, $event);
        GroupNotices::queueReminders();
        GroupNotices::send();
        GroupNotices::queueReminders();

        $this->assertSame(['confirmed', 'reminder'], $this->sentTo($this->ana));
        $this->assertSame(['confirmed'], $this->sentTo($this->ben));

        $this->change($event, ['start_time' => '11:00']);
        CarbonImmutable::setTestNow('2026-12-18 20:00:00');
        GroupNotices::queueReminders();
        $this->assertSame(['confirmed', 'reminder', 'changed', 'reminder'], $this->sentTo($this->ana));
    }

    public function test_a_person_chooses_everything_changes_only_or_nothing(): void
    {
        $event = $this->event();
        $this->actingAs($this->ana)->put('/groups/walkers/email', ['level' => 'changes'])->assertSessionHasNoErrors();
        $this->actingAs($this->ben)->put('/groups/walkers/email', ['level' => 'none'])->assertSessionHasNoErrors();
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        GroupNotices::send();
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");

        $this->assertSame(['cancelled'], $this->sentTo($this->ana));
        // Someone who chose no event email is still told when an event they answered is cancelled.
        $this->assertSame(['cancelled'], $this->sentTo($this->ben));
    }

    public function test_the_choice_of_no_event_email_does_not_stop_a_cancellation_but_the_choice_for_all_groups_does(): void
    {
        $event = $this->event();
        $this->actingAs($this->ben)->put('/groups/walkers/email', ['level' => 'none'])->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->put('/groups/walkers/email', ['level' => 'none'])->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->put('/settings/event-email', ['event_email' => false])->assertSessionHasNoErrors();
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        GroupNotices::send();
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");

        $this->assertSame(['cancelled'], $this->sentTo($this->ben));
        $this->assertSame([], $this->sentTo($this->ana));
    }

    public function test_the_choice_for_all_groups_and_leaving_both_stop_what_is_waiting(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        $this->actingAs($this->ana)->put('/settings/event-email', ['event_email' => false])->assertSessionHasNoErrors();
        $this->actingAs($this->ben)->post('/groups/walkers/leave');

        $this->assertSame([], $this->sentTo($this->ana));
        $this->assertSame([], $this->sentTo($this->ben));
        $this->assertSame(0, GroupNotice::whereNull('outcome')->count());
    }

    public function test_only_so_many_go_in_a_run_and_in_a_day_and_changes_go_first(): void
    {
        config(['groups.mail_per_run' => 1, 'groups.mail_daily_limit' => 2]);
        $event = $this->event();
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");
        GroupNotice::create(['event_id' => $event->id, 'user_id' => $this->ana->id, 'kind' => 'reminder', 'about_start' => $event->start_at]);

        $this->assertSame(1, GroupNotices::send());
        $this->assertSame(1, GroupNotices::send());
        $this->assertSame(0, GroupNotices::send());
        Notification::assertSentTimes(GroupEventMail::class, 2);
        $this->assertSame(['cancelled'], Notification::sent($this->ana, GroupEventMail::class)->pluck('kind')->all());
        $this->assertSame(['cancelled'], Notification::sent($this->ben, GroupEventMail::class)->pluck('kind')->all());
    }

    public function test_news_that_an_event_is_off_goes_after_the_days_limit_and_nothing_else_does(): void
    {
        config(['groups.mail_daily_limit' => 1, 'groups.mail_daily_extra_for_changes' => 5]);
        $event = $this->event();
        $other = $this->event(['title' => 'Another walk']);
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        GroupNotice::query()->delete();
        GroupNotice::create(['event_id' => $other->id, 'user_id' => $this->ana->id, 'kind' => 'new_event']);
        GroupNotice::create(['event_id' => $other->id, 'user_id' => $this->ben->id, 'kind' => 'new_event']);

        $this->assertSame(1, GroupNotices::send());
        $this->assertSame(0, GroupNotices::send());

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");
        $this->assertSame(2, GroupNotices::send());
        $this->assertSame(2, GroupNotice::where('kind', 'cancelled')->where('outcome', 'sent')->count());
        $this->assertSame(1, GroupNotice::where('kind', 'new_event')->whereNull('outcome')->count());
        $this->assertSame(0, GroupNotices::send());
    }

    public function test_news_that_an_event_is_off_has_a_limit_of_its_own_past_the_days_limit(): void
    {
        config(['groups.mail_daily_limit' => 0, 'groups.mail_daily_extra_for_changes' => 1]);
        $event = $this->event();
        $this->answer($this->ana, $event);
        $this->answer($this->ben, $event);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");

        $this->assertSame(1, GroupNotices::send());
        $this->assertSame(0, GroupNotices::send());
        $this->assertSame(1, GroupNotice::where('kind', 'cancelled')->whereNull('outcome')->count());
    }

    public function test_what_is_waiting_for_someone_who_has_dropped_out_or_a_group_that_stopped_is_not_sent(): void
    {
        $event = $this->event();
        $this->answer($this->ana, $event);
        $this->answer($this->ana, $event, 'declined');
        $this->assertSame([], $this->sentTo($this->ana));

        $this->answer($this->ben, $event);
        $this->group->update(['status' => 'archived']);
        $this->assertSame([], $this->sentTo($this->ben));
        $this->assertSame(0, GroupNotice::whereNull('outcome')->count());
    }

    public function test_a_mail_outage_holds_messages_back_and_does_not_drop_them_at_once(): void
    {
        $event = $this->event();
        foreach ([$this->ana, $this->ben, $this->owner, $last = $this->person()] as $user) {
            $this->group->membershipFor($user) ?? $this->group->appoint($user, 'member');
            $this->answer($user, $event);
        }
        $this->mock(Dispatcher::class)->shouldReceive('send')->times(4)->andThrow(new RuntimeException('down'));

        $this->assertSame(0, GroupNotices::send());
        $this->assertSame([1, 1, 1, 0], GroupNotice::orderBy('id')->pluck('attempts')->all());
        // Only the one not yet tried is due again straight away.
        $this->assertSame(0, GroupNotices::send());
        $this->assertFalse(GroupNotices::hasWaiting());
        $this->assertSame(4, GroupNotice::whereNull('outcome')->count());

        CarbonImmutable::setTestNow(now()->addMinutes(6));
        $this->assertTrue(GroupNotices::hasWaiting());
    }

    public function test_nothing_goes_while_groups_is_switched_off(): void
    {
        $this->answer($this->ana, $this->event());
        config(['groups.enabled' => false]);

        $this->assertSame([], $this->sentTo($this->ana));
    }

    public function test_the_link_in_a_message_changes_the_choice_without_signing_in(): void
    {
        $membership = $this->group->membershipFor($this->ana);
        $link = GroupNotices::settingsLink($membership);

        $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/email')->where('group', 'Walkers')->where('level', 'all'));
        $action = $this->get($link)->viewData('page')['props']['action'];
        $this->post($action, ['level' => 'none', 'announcements' => false, 'every_group_off' => true])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('none', $membership->fresh()->event_email);
        $this->assertFalse($membership->fresh()->announcement_email);
        $this->assertFalse(UserProfile::where('user_id', $this->ana->id)->firstOrFail()->event_email);

        // Without the signature, or with another person's number in it, the link does nothing.
        $this->get("/email/events/{$membership->id}")->assertForbidden();
        $this->get(str_replace("/{$membership->id}?", '/'.$this->group->membershipFor($this->ben)->id.'?', $link))->assertForbidden();
    }

    public function test_the_sender_is_started_only_when_something_waits(): void
    {
        $scheduled = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'groups:send-mail'));
        $this->assertSame('4-59/5 * * * *', $scheduled->expression);
        $this->assertFalse($scheduled->filtersPass($this->app));

        $this->answer($this->ana, $this->event());
        $this->assertTrue($scheduled->filtersPass($this->app));
    }
}
