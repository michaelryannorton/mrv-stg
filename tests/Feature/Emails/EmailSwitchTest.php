<?php

namespace Tests\Feature\Emails;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\GroupNotice;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupDigestMail;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupReplyMail;
use App\Support\Emails\EmailCatalog;
use App\Support\Emails\EmailSwitches;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The five emails an administrator can switch off for the whole site. */
class EmailSwitchTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    private User $owner;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 20:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->admin, $this->owner, $this->ana] = [$this->person('administrator'), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function event(string $title = 'River walk', string $date = '2026-12-19'): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => $title, 'date' => $date, 'start_time' => '09:00', 'place' => 'Trailhead', 'audience' => 'group',
        ]);
    }

    private function switch(string $email, bool $on): void
    {
        $this->actingAs($this->admin)->put("/admin/emails/{$email}/switch", ['on' => $on])->assertRedirect()->assertSessionHas('success');
    }

    private function sentKinds(User $user): array
    {
        return Notification::sent($user, GroupEventMail::class)->map(fn (GroupEventMail $mail) => $mail->kind)->all();
    }

    public function test_only_an_administrator_can_switch_and_only_these_five(): void
    {
        foreach (['editor', 'curator', 'resident'] as $role) {
            $this->actingAs($this->person($role))->put('/admin/emails/event-new/switch', ['on' => false])->assertForbidden();
        }
        $this->actingAs($this->admin);
        $switched = [];
        foreach (array_merge(...array_column(EmailCatalog::sections(), 'emails')) as $email) {
            $answer = $this->put("/admin/emails/{$email['key']}/switch", ['on' => false]);
            isset(EmailSwitches::EMAILS[$email['key']]) ? $answer->assertRedirect() : $answer->assertNotFound();
            $answer->isRedirect() && $switched[] = $email['number'];
        }
        $this->assertEqualsCanonicalizing(['E22', 'E23', 'E32', 'E41', 'E43'], $switched);
        $this->assertEqualsCanonicalizing(array_values(EmailSwitches::EMAILS), EmailSwitches::off());
        $this->put('/admin/emails/event-new/switch', [])->assertSessionHasErrors('on');
    }

    public function test_an_email_that_is_off_is_not_sent_and_what_was_missed_is_not_sent_later(): void
    {
        $first = $this->event();
        GroupNotices::announceNew($this->group, $first, $this->owner);
        $this->switch('event-new', false);
        $this->assertSame(0, GroupNotice::whereNull('outcome')->where('kind', 'new_event')->count());

        $second = $this->event('Lake walk');
        GroupNotices::announceNew($this->group, $second, $this->owner);
        // Switched on again before the sender has run: that one was missed too.
        $this->switch('event-new', true);
        GroupNotices::send();
        $this->assertSame([], $this->sentKinds($this->ana));

        $third = $this->event('Hill walk');
        GroupNotices::announceNew($this->group, $third, $this->owner);
        GroupNotices::send();
        $this->assertSame(['new_event'], $this->sentKinds($this->ana));
    }

    public function test_changes_and_cancellations_are_sent_while_the_others_are_off(): void
    {
        $event = $this->event();
        foreach (array_keys(EmailSwitches::EMAILS) as $email) {
            $this->switch($email, false);
        }
        EventResponses::answer($event, $this->ana, 'going', false);
        GroupNotices::send();
        $this->assertSame([], $this->sentKinds($this->ana));

        GroupNotices::queue($event, [$this->ana->id], 'changed');
        GroupNotices::send();
        $this->assertSame(['changed'], $this->sentKinds($this->ana));
        $event->update(['status' => 'cancelled']);
        GroupNotices::queue($event, [$this->ana->id], 'cancelled');
        GroupNotices::send();
        $this->assertSame(['changed', 'cancelled'], $this->sentKinds($this->ana));
    }

    public function test_someone_whose_request_was_approved_is_told_in_any_case(): void
    {
        $event = $this->event();
        $response = EventResponse::forceCreate(['event_id' => $event->id, 'user_id' => $this->ana->id, 'answer' => 'requested']);
        EventResponses::approve($event, $response);
        // Also when it was waiting at the moment of the switch.
        $this->switch('event-confirmed', false);
        GroupNotices::send();
        $this->assertSame(['confirmed'], $this->sentKinds($this->ana));
    }

    public function test_it_is_left_out_of_the_daily_summary_too(): void
    {
        UserProfile::updateOrCreate(['user_id' => $this->ana->id], ['email_digest' => true]);
        $topic = GroupTopic::forceCreate(['uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'author_id' => $this->ana->id, 'title' => 'Boots', 'body' => 'Which?']);
        GroupReply::forceCreate(['group_topic_id' => $topic->id, 'author_id' => $this->owner->id, 'body' => 'Any.']);
        $this->switch('conversation-reply', false);
        GroupNotices::queueReply($topic, $this->owner->id);
        $this->event();
        GroupNotices::announceNew($this->group, Event::withoutGlobalScopes()->latest('id')->first(), $this->owner);
        GroupNotices::send();

        Notification::assertNotSentTo($this->ana, GroupReplyMail::class);
        Notification::assertSentTo($this->ana, GroupDigestMail::class, fn (GroupDigestMail $mail) => array_column($mail->items, 'kind') === ['new_event']);
    }

    public function test_the_screens_say_that_it_is_off_and_who_did_it(): void
    {
        $shown = fn () => collect($this->actingAs($this->admin)->get('/admin/emails')->viewData('page')['props']['sections'])
            ->flatMap(fn ($section) => $section['emails'])->whereNotNull('off')->pluck('off.by', 'key')->all();
        $this->assertSame([], $shown());
        $this->switch('event-reminder', false);
        $this->switch('event-reminder', false);
        $this->assertSame(['event-reminder' => $this->admin->name], $shown());
        $this->get('/admin/emails/event-reminder')->assertInertia(fn (Assert $page) => $page
            ->where('switch.on', false)->has('switch.history', 1)->where('switch.history.0.by', $this->admin->name)
            ->where('switch.history.0.at', 'Dec 14, 2026, 12:00 PM Pacific'));
        $this->get('/admin/emails/event-cancelled')->assertInertia(fn (Assert $page) => $page->where('switch', null));

        // The member's choices say so, on the group's page and from the link in an email.
        $membership = $this->group->membershipFor($this->ana);
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('emailsOff', ['reminder'])->where('emailLevel', 'all'));
        auth()->logout();
        $this->get(URL::signedRoute('groups.unsubscribe.show', ['membership' => $membership->id], absolute: false))
            ->assertInertia(fn (Assert $page) => $page->where('emailsOff', ['reminder']));
    }
}
