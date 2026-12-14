<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupNotice;
use App\Models\GroupTopic;
use App\Models\User;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupReplyMail;
use App\Support\Groups\Blocks;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use App\Support\Groups\Moderation;
use App\Support\Groups\RepeatingEvents;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroupAlertTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner');
        $this->ana = $this->person('member');
        $this->ben = $this->person('member');
        $this->later();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function later(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(10));
    }

    private function values(array $changes = []): array
    {
        return ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', ...$changes];
    }

    private function schedule(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)->orderBy('id')->firstOrFail();
    }

    private function eventMail(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupEventMail::class)->pluck('kind')->all();
    }

    private function start(User $as, string $title = 'Where next?'): GroupTopic
    {
        $this->actingAs($as)->post('/groups/walkers/topics', ['title' => $title, 'body' => 'Ideas, please.'])->assertSessionHasNoErrors();
        $this->later();

        return GroupTopic::latest('id')->firstOrFail();
    }

    private function reply(User $as, GroupTopic $topic, string $body = 'The river path.'): void
    {
        $this->actingAs($as)->post(route('groups.topics.replies.store', ['walkers', $topic->uuid]), ['body' => $body])->assertSessionHasNoErrors();
        $this->later();
    }

    private function open(User $as, GroupTopic $topic): void
    {
        $this->actingAs($as)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->later();
    }

    private function assertNew(User $as, bool $new): void
    {
        $this->actingAs($as)->get('/groups/walkers/topics')->assertInertia(fn (Assert $page) => $page->where('topics.0.unread', $new));
        $this->actingAs($as)->get('/groups')->assertInertia(fn (Assert $page) => $page->where('groups.0.unread', $new ? 1 : 0));
    }

    private function replyMails(User $user): int
    {
        GroupNotices::send();

        return Notification::sent($user, GroupReplyMail::class)->count();
    }

    public function test_members_are_told_of_a_new_event_but_not_of_a_draft_until_it_is_published(): void
    {
        $event = $this->schedule(['draft' => true]);
        $this->assertSame(0, GroupNotice::count());

        $this->ben->refresh();
        $this->group->membershipFor($this->ben)->update(['new_event_email' => false]);
        $this->actingAs($this->owner)->put("/groups/walkers/events/{$event->uuid}", $this->values())->assertSessionHasNoErrors();

        $this->assertSame(['new_event'], $this->eventMail($this->ana));
        $this->assertSame([], $this->eventMail($this->ben));
        $this->assertSame([], $this->eventMail($this->owner));

        // Saving it again, or taking it back and publishing it again, tells nobody twice.
        $this->actingAs($this->owner)->put("/groups/walkers/events/{$event->uuid}", $this->values(['draft' => true]));
        $this->actingAs($this->owner)->put("/groups/walkers/events/{$event->uuid}", $this->values());
        $this->assertSame(['new_event'], $this->eventMail($this->ana));
    }

    public function test_a_repeating_event_is_announced_once_and_an_invitation_only_one_not_at_all(): void
    {
        $this->schedule(['repeat' => 'weekly']);
        $this->assertSame(['new_event'], $this->eventMail($this->ana));
        CarbonImmutable::setTestNow('2027-02-01 12:00:00');
        RepeatingEvents::extendAll();
        $this->assertSame(['new_event'], $this->eventMail($this->ana));

        $this->schedule(['title' => 'Supper', 'date' => '2027-02-10', 'invite_only' => true]);
        $this->assertSame(0, GroupNotice::where('kind', 'new_event')->whereNull('outcome')->count());
    }

    public function test_a_place_told_only_to_those_going_is_left_out_of_the_new_event_email(): void
    {
        $this->schedule(['place' => 'Back room', 'hide_location' => true]);
        GroupNotices::send();

        $this->assertNull(Notification::sent($this->ana, GroupEventMail::class)->first()->place);
    }

    public function test_a_conversation_is_marked_new_until_it_is_opened(): void
    {
        $topic = $this->start($this->owner);
        $this->assertNew($this->ana, true);
        $this->assertNew($this->owner, false);

        $this->open($this->ana, $topic);
        $this->assertNew($this->ana, false);

        $this->reply($this->ana, $topic);
        $this->assertNew($this->ana, false);
        $this->assertNew($this->owner, true);

        // Someone who joins afterwards is not told that all of it is new.
        $this->assertNew($this->person('member'), false);
    }

    public function test_replies_are_emailed_once_until_the_conversation_is_opened(): void
    {
        $topic = $this->start($this->owner);
        $this->reply($this->ana, $topic, 'A secret route.');

        $this->assertSame(1, $this->replyMails($this->owner));
        $this->assertSame(0, $this->replyMails($this->ana));
        $this->assertSame(0, $this->replyMails($this->ben), 'Ben has not written in it.');
        $mail = Notification::sent($this->owner, GroupReplyMail::class)->first()->toMail($this->owner);
        $this->assertStringNotContainsString('secret', (string) $mail->render());

        $this->reply($this->ben, $topic);
        $this->assertSame(1, $this->replyMails($this->owner), 'No second email before they have looked.');
        $this->assertSame(1, $this->replyMails($this->ana));

        $this->open($this->owner, $topic);
        $this->reply($this->ben, $topic);
        $this->assertSame(2, $this->replyMails($this->owner));
    }

    public function test_reply_email_is_dropped_when_read_removed_blocked_or_turned_off(): void
    {
        $topic = $this->start($this->owner);
        $this->reply($this->ana, $topic);
        $this->open($this->owner, $topic);
        $this->assertSame(0, $this->replyMails($this->owner), 'Read before it went.');

        $this->reply($this->ana, $topic);
        $topic->replies()->update(['removed_at' => now()]);
        $this->assertSame(0, $this->replyMails($this->owner), 'Taken down before it went.');

        $this->actingAs($this->owner)->put('/groups/walkers/email', ['replies' => false])->assertSessionHasNoErrors();
        $this->reply($this->ana, $topic);
        $this->assertSame(0, $this->replyMails($this->owner));

        $this->actingAs($this->owner)->put('/groups/walkers/email', ['replies' => true]);
        Blocks::add($this->owner, $this->ana->id);
        $this->reply($this->ana, $topic);
        $this->assertSame(0, $this->replyMails($this->owner));
    }

    public function test_a_reply_that_waited_is_emailed_when_it_is_approved(): void
    {
        $topic = $this->start($this->owner);
        $this->group->update(['post_approval' => 'all']);
        $reply = Conversations::reply($topic->fresh(), $this->ana, 'Waiting words.');
        $this->assertSame(0, GroupNotice::where('kind', 'reply')->count());
        $this->open($this->ben, $topic);
        $this->assertNew($this->ben, false);

        Moderation::approve($this->group, $reply, $this->owner);

        // It is new to someone who opened the conversation while the reply was still waiting.
        $this->assertNew($this->ben, true);
        $this->assertSame(0, $this->replyMails($this->ana));
        $this->assertSame(0, $this->replyMails($this->owner), 'They approved it, so they have read it.');
    }
}
