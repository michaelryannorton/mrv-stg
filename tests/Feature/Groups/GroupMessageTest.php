<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\Report;
use App\Models\User;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupMessageMail;
use App\Notifications\ReportReceived;
use App\Support\Emails\EmailPreview;
use App\Support\Groups\Blocks;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupMessageTest extends TestCase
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

    private function event(): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'audience' => 'group',
        ]);
    }

    private function announce(?User $as = null, array $data = [])
    {
        return $this->actingAs($as ?? $this->owner)
            ->post('/groups/walkers/announce', ['subject' => 'Bring water', 'body' => 'It will be warm.', ...$data]);
    }

    /** @return list<string> the subjects of what this person was emailed by leaders, after one run */
    private function written(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupMessageMail::class)->pluck('subjectLine')->all();
    }

    public function test_an_announcement_reaches_the_other_members_by_page_and_email(): void
    {
        $outsider = $this->person();
        $this->announce()->assertRedirect('/groups/walkers')->assertSessionHasNoErrors();

        $this->assertSame(['Bring water'], $this->written($this->ana));
        $this->assertSame(['Bring water'], $this->written($this->ben));
        $this->assertSame([], $this->written($this->owner));
        $this->assertSame([], $this->written($outsider));
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('messages', 1)->where('messages.0.body', 'It will be warm.')->where('messages.0.delivery', null)
            ->where('messages.0.canRemove', false)->where('announceUrl', null));
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.delivery', ['sent' => 2, 'waiting' => 0])->where('messages.0.canReport', false));
        $this->actingAs($outsider)->get('/groups/walkers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->missing('members')->missing('messages')->missing('topics'));
    }

    public function test_only_leaders_send_and_moderators_only_where_the_group_allows(): void
    {
        $this->announce($this->ana)->assertForbidden();
        $this->group->membershipFor($this->ana)->update(['role' => 'moderator']);
        $this->announce($this->ana)->assertForbidden();

        $this->group->update(['moderators_can_message' => true]);
        $this->announce($this->ana)->assertSessionHasNoErrors();

        $this->group->update(['status' => 'archived']);
        $this->announce()->assertForbidden();
    }

    public function test_what_is_typed_arrives_as_typed_and_cannot_hide_a_link_behind_other_words(): void
    {
        $body = "Meet (by the gate).\n[Our page](https://example.org/x) <b>bold</b>";
        $this->announce(null, ['body' => $body]);
        GroupNotices::send();

        Notification::assertSentTo($this->ana, GroupMessageMail::class, function (GroupMessageMail $mail) {
            $sent = EmailPreview::of($mail, $this->ana);
            [$html, $text] = [$sent->html, $sent->text];
            $this->assertSame('Walkers: Bring water', $sent->subject);
            $this->assertStringContainsString("Meet (by the gate).\n[Our page](https://example.org/x) <b>bold</b>", $text);
            $this->assertStringContainsString('[Our page](https://example.org/x) &lt;b&gt;bold&lt;/b&gt;', $html);
            $this->assertStringNotContainsString('href="https://example.org', $html);
            $this->assertStringContainsString('Meet (by the gate).', $text);
            $this->assertStringContainsString('signature=', $text);
            $this->assertStringNotContainsString($this->owner->name, $html.$text);
            $this->assertStringNotContainsString($this->owner->email, $html.$text);

            return true;
        });
    }

    public function test_a_message_about_an_event_reaches_those_who_answered(): void
    {
        $event = $this->event();
        EventResponses::answer($event, $this->ana, 'interested', false);
        EventResponses::answer($event, $this->ben, 'declined', false);
        $address = "/groups/walkers/events/{$event->uuid}";

        $this->actingAs($this->owner)->post("{$address}/message", ['subject' => 'Side gate', 'body' => 'Use the side gate.'])
            ->assertRedirect($address)->assertSessionHasNoErrors();

        $this->assertSame(['Side gate'], $this->written($this->ana));
        $this->assertSame([], $this->written($this->ben));
        $this->actingAs($this->ana)->get($address)->assertInertia(fn (Assert $page) => $page->has('messages', 1));
        $this->actingAs($this->ben)->get($address)->assertInertia(fn (Assert $page) => $page->has('messages', 0));
        // It is not an announcement.
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('messages', 0));
    }

    public function test_announcements_have_their_own_choice_and_event_messages_follow_the_event_choice(): void
    {
        $event = $this->event();
        EventResponses::answer($event, $this->ana, 'going', false);
        EventResponses::answer($event, $this->ben, 'going', false);
        $this->actingAs($this->ana)->put('/groups/walkers/email', ['announcements' => false])->assertSessionHasNoErrors();
        $this->actingAs($this->ben)->put('/groups/walkers/email', ['level' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame('all', $this->group->membershipFor($this->ana)->event_email);

        $this->announce();
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/message", ['subject' => 'Side gate', 'body' => 'x']);

        $this->assertSame(['Side gate'], $this->written($this->ana));
        $this->assertSame(['Bring water'], $this->written($this->ben));
        Notification::assertNotSentTo($this->ben, GroupEventMail::class);
    }

    public function test_a_group_and_an_event_can_be_written_to_only_so_often(): void
    {
        foreach (['One', 'Two', 'Three'] as $subject) {
            $this->announce(null, ['subject' => $subject])->assertSessionHasNoErrors();
        }
        $this->announce()->assertSessionHasErrors('body');
        $this->assertStringContainsString('December 21', session('errors')->first('body'));
        $this->assertSame(3, GroupMessage::count());

        // An event has its own allowance.
        $event = $this->event();
        EventResponses::answer($event, $this->ana, 'going', false);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/message", ['subject' => 'x', 'body' => 'x'])
            ->assertSessionHasNoErrors();

        CarbonImmutable::setTestNow('2026-12-21 13:00:00');
        $this->announce()->assertSessionHasNoErrors();
    }

    public function test_a_removed_message_leaves_the_page_and_what_was_not_sent_stays_unsent(): void
    {
        $this->announce();
        $message = GroupMessage::firstOrFail();
        $this->actingAs($this->ana)->delete("/groups/walkers/messages/{$message->id}")->assertForbidden();

        $this->actingAs($this->owner)->delete("/groups/walkers/messages/{$message->id}")->assertSessionHasNoErrors();

        $this->assertSame([], $this->written($this->ana));
        $this->assertSame(0, GroupNotice::whereNull('outcome')->count());
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('messages', 0));
    }

    public function test_a_member_reports_a_message_to_administrators_who_can_remove_it(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $this->announce();
        $message = GroupMessage::firstOrFail();
        $outsider = $this->person();
        $report = ['category' => 'spam', 'description' => 'Selling things'];
        $address = "/groups/walkers/messages/{$message->id}/report";

        $this->actingAs($outsider)->post($address, $report)->assertNotFound();
        $this->actingAs($this->owner)->post($address, $report)->assertForbidden();
        $this->actingAs($this->ana)->post($address, $report)->assertSessionHasNoErrors();

        $filed = Report::firstOrFail();
        $this->assertTrue($filed->admin_only);
        $this->assertSame($this->owner->id, $filed->subject_user_id);
        $this->assertSame('It will be warm.', $filed->snapshot['message']);
        Notification::assertSentTo($admin, ReportReceived::class);

        $this->actingAs($admin)->put("/admin/reports/{$filed->id}", ['status' => 'open', 'action' => 'remove_message'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($message->fresh()->removed_at);
        $this->assertSame('actioned', $filed->fresh()->status);
    }

    public function test_a_blocked_leader_is_not_named_beside_an_announcement(): void
    {
        $this->announce();
        Blocks::add($this->ana, $this->owner->id);

        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('messages.0.author', null));
        $this->actingAs($this->ben)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('messages.0.author', $this->owner->name));
    }
}
