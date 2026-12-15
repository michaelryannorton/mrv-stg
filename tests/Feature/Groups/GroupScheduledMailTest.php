<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\ModerationLog;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupDigestMail;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupMessageMail;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Announcements put off to a later time, quiet hours, and the morning summary email. */
class GroupScheduledMailTest extends TestCase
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
        // 04:00 in Pacific time on 2026-12-14.
        $this->at('2026-12-14 12:00:00');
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

    /** A UTC time. */
    private function at(string $utc): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));
    }

    private function person(): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    private function announce(array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)
            ->post('/groups/walkers/announce', ['subject' => 'Bring water', 'body' => 'It will be warm.', ...$data]);
    }

    /** What was typed for a Pacific time this many hours from now. */
    private function typed(float $hours): string
    {
        return now('America/Los_Angeles')->addMinutes((int) ($hours * 60))->format('Y-m-d\TH:i');
    }

    private function profile(User $user, array $values): void
    {
        UserProfile::updateOrCreate(['user_id' => $user->id], $values);
    }

    /** @return list<string> */
    private function written(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupMessageMail::class)->pluck('subjectLine')->all();
    }

    public function test_a_scheduled_announcement_waits_for_its_time_and_then_goes_to_the_members(): void
    {
        $this->announce(['send_at' => $this->typed(5)])->assertSessionHasNoErrors();

        $message = GroupMessage::firstOrFail();
        $this->assertNull($message->queued_at);
        $this->assertSame(0, GroupNotice::count());
        $this->assertTrue(ModerationLog::where('action', 'message_scheduled')->exists());
        $this->assertSame([], $this->written($this->ana));
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('messages', 0)->has('scheduledMessages', 0));
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('messages', 0)->has('scheduledMessages', 1)->where('scheduledMessages.0.subject', 'Bring water'));
        $this->assertFalse(GroupNotices::hasWaiting());

        $this->at('2026-12-14 17:30:00');
        $this->assertTrue(GroupNotices::hasWaiting());
        $this->assertSame(['Bring water'], $this->written($this->ana));
        $this->assertSame(['Bring water'], $this->written($this->ben));
        $this->assertSame([], $this->written($this->owner));
        $this->assertNotNull($message->fresh()->queued_at);
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('messages', 1));
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('scheduledMessages', 0)->where('messages.0.delivery', ['sent' => 2, 'waiting' => 0]));
    }

    public function test_the_time_must_be_soon_enough_to_matter_and_not_too_far_off(): void
    {
        $this->announce(['send_at' => $this->typed(0.05)])->assertSessionHasErrors('send_at');
        $this->announce(['send_at' => $this->typed(24 * 61)])->assertSessionHasErrors('send_at');
        $this->announce(['send_at' => 'tomorrow'])->assertSessionHasErrors('send_at');
        $this->assertSame(0, GroupMessage::count());

        $this->announce(['send_at' => $this->typed(24 * 59)])->assertSessionHasNoErrors();
        $this->assertSame(1, GroupMessage::count());
    }

    public function test_only_those_who_may_announce_may_schedule_and_a_message_about_an_event_goes_at_once(): void
    {
        $this->announce(['send_at' => $this->typed(3)], $this->ana)->assertForbidden();
        $this->assertSame(0, GroupMessage::count());

        $event = GroupEvents::save($this->group, $this->owner, ['title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'audience' => 'group']);
        EventResponses::answer($event, $this->ana, 'going', false);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/message", ['subject' => 'Parking', 'body' => 'Use the lot.', 'send_at' => $this->typed(3)]);

        $this->assertNull(GroupMessage::firstOrFail()->send_at);
        $this->assertSame(['Parking'], $this->written($this->ana));
    }

    public function test_a_leader_cancels_a_scheduled_announcement_and_it_does_not_count_against_the_limit(): void
    {
        foreach (range(1, 3) as $hours) {
            $this->announce(['send_at' => $this->typed($hours + 1), 'subject' => "Later {$hours}"])->assertSessionHasNoErrors();
        }
        // Three are waiting, so a fourth is refused.
        $this->announce(['subject' => 'Now'])->assertSessionHasErrors('body');

        $first = GroupMessage::where('subject', 'Later 1')->firstOrFail();
        $this->actingAs($this->ana)->delete("/groups/walkers/messages/{$first->id}")->assertForbidden();
        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$first->id}")->assertSessionHas('success', __('groups.done.message_cancelled'));

        $this->assertTrue(ModerationLog::where('action', 'message_cancelled')->exists());
        $this->announce(['subject' => 'Now'])->assertSessionHasNoErrors();
        $this->at('2026-12-14 20:00:00');
        $this->assertSame(['Now', 'Later 2', 'Later 3'], $this->written($this->ana));
    }

    public function test_a_waiting_announcement_cannot_be_reported_or_seen_by_members(): void
    {
        $this->announce(['send_at' => $this->typed(5)]);
        $message = GroupMessage::firstOrFail();

        $this->actingAs($this->ana)->post("/groups/walkers/messages/{$message->id}/report", ['category' => 'spam'])->assertNotFound();
    }

    public function test_pausing_announcements_cancels_those_waiting(): void
    {
        $this->announce(['send_at' => $this->typed(5)]);
        $this->actingAs($this->owner)->put('/groups/walkers/moderation/pause', ['what' => 'messages', 'on' => true]);

        $message = GroupMessage::firstOrFail();
        $this->assertNotNull($message->cancelled_at);
        $this->assertSame('paused', $message->cancel_reason);
        $this->assertNull($message->removed_at);
        $this->at('2026-12-14 20:00:00');
        $this->assertSame([], $this->written($this->ana));
        $this->assertSame(0, GroupNotice::count());
    }

    public function test_one_that_can_no_longer_go_when_its_time_comes_is_cancelled(): void
    {
        $this->announce(['send_at' => $this->typed(5)]);
        $this->group->update(['status' => 'archived']);

        $this->at('2026-12-14 20:00:00');
        $this->assertSame([], $this->written($this->ana));
        $message = GroupMessage::firstOrFail();
        $this->assertNotNull($message->cancelled_at);
        $this->assertSame('cannot_go', $message->cancel_reason);
        $this->assertNull($message->removed_at);
        $this->assertNull($message->queued_at);
        $this->assertSame(0, GroupNotice::count());
        $this->assertTrue(ModerationLog::where('action', 'message_cancelled')->exists());
    }

    public function test_a_cancelled_announcement_stays_in_the_leaders_queue_marked_cancelled_and_nobody_is_told(): void
    {
        $this->announce(['send_at' => $this->typed(5), 'subject' => 'Trail day']);
        $message = GroupMessage::firstOrFail();

        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}")->assertSessionHas('success');

        $message->refresh();
        $this->assertNotNull($message->cancelled_at);
        $this->assertSame('author', $message->cancel_reason);
        $this->assertNull($message->removed_at);
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('scheduledMessages', 0)->has('cancelledMessages', 1)
            ->where('cancelledMessages.0.subject', 'Trail day')->where('cancelledMessages.0.reason', 'author')->where('cancelledMessages.0.canResume', true));
        // Members are shown nothing, before or after its time, and no email or notice is made.
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('messages', 0)->has('scheduledMessages', 0)->has('cancelledMessages', 0));
        $this->at('2026-12-14 20:00:00');
        $this->assertSame([], $this->written($this->ana));
        $this->assertSame(0, GroupNotice::count());
        $this->actingAs($this->ana)->post("/groups/walkers/messages/{$message->id}/report", ['category' => 'spam'])->assertNotFound();
    }

    public function test_a_cancelled_announcement_is_put_back_with_a_new_time_and_goes_out_then(): void
    {
        $this->announce(['send_at' => $this->typed(2), 'subject' => 'Trail day']);
        $message = GroupMessage::firstOrFail();
        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}");
        $co = $this->person();
        $this->group->appoint($co, 'co_organizer');

        $this->actingAs($this->ana)->post("/groups/walkers/messages/{$message->id}/resume", ['send_at' => $this->typed(4)])->assertForbidden();
        $this->actingAs($co)->post("/groups/walkers/messages/{$message->id}/resume", ['send_at' => $this->typed(0.05)])->assertSessionHasErrors('send_at');
        $this->actingAs($co)->post("/groups/walkers/messages/{$message->id}/resume", ['send_at' => $this->typed(4)])->assertSessionHasNoErrors();

        $message->refresh();
        $this->assertNull($message->cancelled_at);
        $this->assertNull($message->cancel_reason);
        $this->assertSame($co->id, $message->author_id);
        $this->assertTrue(ModerationLog::where('action', 'message_resumed')->exists());
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('scheduledMessages', 1)->has('cancelledMessages', 0));
        $this->at('2026-12-14 17:00:00');
        $this->assertSame(['Trail day'], $this->written($this->ana));
    }

    public function test_a_cancelled_announcement_is_not_put_back_while_announcements_are_paused_or_over_the_limit(): void
    {
        $this->announce(['send_at' => $this->typed(2), 'subject' => 'Trail day']);
        $message = GroupMessage::firstOrFail();
        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}");
        foreach (range(1, 3) as $hours) {
            $this->announce(['send_at' => $this->typed($hours + 3), 'subject' => "Later {$hours}"])->assertSessionHasNoErrors();
        }

        // Three others are waiting: a cancelled one does not count until it is put back, and then it would be a fourth.
        $this->actingAs($this->owner)->post("/groups/walkers/messages/{$message->id}/resume", ['send_at' => $this->typed(9)])->assertSessionHasErrors('send_at');
        $this->assertNotNull($message->fresh()->cancelled_at);

        $this->group->update(['messages_paused_at' => now()]);
        $this->actingAs($this->owner)->post("/groups/walkers/messages/{$message->id}/resume", ['send_at' => $this->typed(9)])->assertSessionHas('error');
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->where('cancelledMessages.0.canResume', false));
    }

    public function test_a_cancelled_announcement_is_copied_into_a_new_one_and_can_be_cleared_from_the_queue(): void
    {
        $this->announce(['send_at' => $this->typed(2), 'subject' => 'Trail day', 'body' => 'Bring boots.']);
        $message = GroupMessage::firstOrFail();
        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}");

        $this->actingAs($this->owner)->get("/groups/walkers/announce?copy={$message->id}")->assertInertia(fn (Assert $page) => $page
            ->where('copy', ['subject' => 'Trail day', 'body' => 'Bring boots.']));
        $this->actingAs($this->owner)->get('/groups/walkers/announce')->assertInertia(fn (Assert $page) => $page->where('copy', null));
        // A copy is a new message, written as any other, with the person copying as its writer.
        $this->announce(['subject' => 'Trail day, again', 'body' => 'Bring boots and water.'], $this->owner)->assertSessionHasNoErrors();
        $this->assertSame(2, GroupMessage::count());

        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}")->assertSessionHas('success', __('groups.done.message_removed'));
        $this->assertNotNull($message->fresh()->removed_at);
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('cancelledMessages', 0));
    }

    public function test_quiet_hours_hold_email_until_they_end(): void
    {
        $this->profile($this->ana, ['quiet_from' => 22, 'quiet_until' => 7]);
        $this->at('2026-12-15 08:00:00');
        $this->announce();

        $this->assertSame(['Bring water'], $this->written($this->ben));
        $this->assertSame([], $this->written($this->ana));
        $held = GroupNotice::where('user_id', $this->ana->id)->firstOrFail();
        $this->assertNull($held->outcome);
        $this->assertSame('2026-12-15 15:00:00', $held->retry_at->utc()->format('Y-m-d H:i:s'));
        $this->assertFalse(GroupNotices::hasWaiting());

        $this->at('2026-12-15 15:05:00');
        $this->assertSame(['Bring water'], $this->written($this->ana));
    }

    public function test_quiet_hours_within_one_day_work_too(): void
    {
        $this->profile($this->ana, ['quiet_from' => 12, 'quiet_until' => 14]);
        $this->at('2026-12-14 21:30:00');
        $this->announce();

        $this->assertSame([], $this->written($this->ana));
        $this->assertSame('2026-12-14 22:00:00', GroupNotice::where('user_id', $this->ana->id)->firstOrFail()->retry_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_news_that_a_near_event_is_cancelled_is_not_held_but_other_news_is(): void
    {
        $event = GroupEvents::save($this->group, $this->owner, ['title' => 'River walk', 'date' => '2026-12-15', 'start_time' => '06:00', 'audience' => 'group']);
        EventResponses::answer($event, $this->ana, 'going', false);
        $this->at('2026-12-15 08:00:00');
        $this->profile($this->ana, ['quiet_from' => 22, 'quiet_until' => 7]);
        GroupNotice::query()->delete();

        // The confirmation is held; the cancellation, with the event six hours off, is not.
        GroupNotices::queue($event, [$this->ana->id], 'confirmed');
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");
        GroupNotices::send();

        $kinds = Notification::sent($this->ana, GroupEventMail::class)->pluck('kind')->all();
        $this->assertSame(['cancelled'], $kinds);
        $this->assertSame(1, GroupNotice::where('user_id', $this->ana->id)->where('kind', 'confirmed')->whereNull('outcome')->whereNotNull('retry_at')->count());
    }

    public function test_news_of_an_event_more_than_twelve_hours_off_waits_for_the_quiet_hours_to_end(): void
    {
        $event = GroupEvents::save($this->group, $this->owner, ['title' => 'River walk', 'date' => '2026-12-17', 'start_time' => '09:00', 'audience' => 'group']);
        EventResponses::answer($event, $this->ana, 'going', false);
        $this->at('2026-12-15 08:00:00');
        $this->profile($this->ana, ['quiet_from' => 22, 'quiet_until' => 7]);
        GroupNotice::query()->delete();
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");

        GroupNotices::send();
        $this->assertSame([], Notification::sent($this->ana, GroupEventMail::class)->all());
        $this->at('2026-12-15 15:05:00');
        GroupNotices::send();
        $this->assertSame(['cancelled'], Notification::sent($this->ana, GroupEventMail::class)->pluck('kind')->all());
    }

    public function test_the_hours_must_be_a_pair_and_different(): void
    {
        $this->actingAs($this->ana);
        $this->put('/settings/event-email-timing', ['quiet_from' => 22, 'quiet_until' => null, 'email_digest' => false])->assertSessionHasErrors('quiet_from');
        $this->put('/settings/event-email-timing', ['quiet_from' => 9, 'quiet_until' => 9, 'email_digest' => false])->assertSessionHasErrors('quiet_from');
        $this->put('/settings/event-email-timing', ['quiet_from' => 24, 'quiet_until' => 5, 'email_digest' => false])->assertSessionHasErrors('quiet_from');
        $this->assertNull($this->ana->fresh()->profile?->quiet_from);

        $this->put('/settings/event-email-timing', ['quiet_from' => 22, 'quiet_until' => 7, 'email_digest' => true])->assertSessionHasNoErrors();
        $profile = $this->ana->fresh()->profile;
        $this->assertSame([22, 7, true], [$profile->quiet_from, $profile->quiet_until, $profile->email_digest]);
        $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
            ->where('emailTiming', ['from' => 22, 'until' => 7, 'digest' => true]));

        $this->put('/settings/event-email-timing', ['quiet_from' => null, 'quiet_until' => null, 'email_digest' => false])->assertSessionHasNoErrors();
        $this->assertNull($this->ana->fresh()->profile->quiet_from);
    }

    public function test_the_summary_gathers_a_days_news_into_one_email_from_eight_in_the_morning(): void
    {
        $this->profile($this->ana, ['email_digest' => true]);
        $this->announce(['subject' => 'First']);
        $this->announce(['subject' => 'Second']);

        // 04:00 Pacific: ben has his two at once; ana's wait, and nothing keeps the scheduler busy.
        $this->assertSame(['First', 'Second'], $this->written($this->ben));
        $this->assertSame([], $this->written($this->ana));
        $this->assertSame([], Notification::sent($this->ana, GroupDigestMail::class)->all());
        $this->assertFalse(GroupNotices::hasWaiting());

        $this->at('2026-12-14 16:30:00');
        $this->assertTrue(GroupNotices::hasWaiting());
        GroupNotices::send();

        $mails = Notification::sent($this->ana, GroupDigestMail::class);
        $this->assertCount(1, $mails);
        $this->assertSame(['First', 'Second'], collect($mails->first()->items)->pluck('title')->all());
        $this->assertSame([], Notification::sent($this->ana, GroupMessageMail::class)->all());
        $this->assertSame(2, GroupNotice::where('user_id', $this->ana->id)->where('outcome', 'sent')->count());
        $this->assertSame(1, GroupNotice::where('user_id', $this->ana->id)->where('in_digest', false)->count());
        $this->assertFalse(GroupNotices::hasWaiting());

        $mail = $mails->first()->toMail($this->ana);
        $this->assertStringContainsString('2 things new', $mail->subject);
    }

    public function test_the_summary_leaves_out_what_no_longer_applies_and_is_not_sent_when_nothing_is_left(): void
    {
        $this->profile($this->ana, ['email_digest' => true]);
        $this->announce(['subject' => 'First']);
        $this->announce(['subject' => 'Second']);
        $this->actingAs($this->owner)->delete('/groups/walkers/messages/'.GroupMessage::where('subject', 'First')->value('id'));
        $this->at('2026-12-14 16:30:00');

        GroupNotices::send();
        $this->assertSame(['Second'], collect(Notification::sent($this->ana, GroupDigestMail::class)->first()->items)->pluck('title')->all());

        $this->announce(['subject' => 'Third']);
        $this->actingAs($this->owner)->delete('/groups/walkers/messages/'.GroupMessage::where('subject', 'Third')->value('id'));
        GroupNotices::send();
        $this->assertCount(1, Notification::sent($this->ana, GroupDigestMail::class));
    }

    public function test_what_changes_a_persons_plans_comes_alone_even_with_the_summary_on(): void
    {
        $event = GroupEvents::save($this->group, $this->owner, ['title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'audience' => 'group']);
        EventResponses::answer($event, $this->ana, 'going', false);
        $this->profile($this->ana, ['email_digest' => true]);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel");

        GroupNotices::send();

        $this->assertSame(['cancelled'], Notification::sent($this->ana, GroupEventMail::class)->pluck('kind')->all());
    }

    public function test_the_summary_waits_for_the_end_of_the_persons_quiet_hours(): void
    {
        $this->profile($this->ana, ['email_digest' => true, 'quiet_from' => 7, 'quiet_until' => 9]);
        $this->announce();
        $this->at('2026-12-14 16:30:00');

        GroupNotices::send();
        $this->assertSame([], Notification::sent($this->ana, GroupDigestMail::class)->all());
        $this->assertFalse(GroupNotices::hasWaiting());

        $this->at('2026-12-14 17:05:00');
        GroupNotices::send();
        $this->assertCount(1, Notification::sent($this->ana, GroupDigestMail::class));
    }

    public function test_a_summary_counts_once_against_the_daily_limit(): void
    {
        config(['groups.mail_daily_limit' => 1]);
        $this->group->membershipFor($this->ben)->update(['announcement_email' => false]);
        $this->profile($this->ana, ['email_digest' => true]);
        $this->announce(['subject' => 'First']);
        $this->announce(['subject' => 'Second']);
        $this->at('2026-12-14 16:30:00');

        GroupNotices::send();

        $this->assertCount(1, Notification::sent($this->ana, GroupDigestMail::class));
        $this->assertSame(2, GroupNotice::where('user_id', $this->ana->id)->where('outcome', 'sent')->count());
        $this->assertSame(1, GroupNotice::where('outcome', 'sent')->where('in_digest', false)->count());
    }
}
