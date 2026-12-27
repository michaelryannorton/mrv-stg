<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\GroupNotice;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\SafetyLog;
use App\Models\User;
use App\Notifications\ContentWaitingForReview;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\Conversations;
use App\Support\Groups\Invitations;
use App\Support\Groups\LeaderWaiting;
use App\Support\Groups\MemberActivity;
use App\Support\Groups\TopicReads;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\TrustTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A topic or reply held for review: seen by its author and no one else, until a reviewer approves it. */
class ContentHoldTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $newcomer;

    private User $owner;

    private User $member;

    private User $admin;

    private const PHONE = 'Call me on 760-555-1234 for a great offer';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner', 60);
        $this->member = $this->person('member', 60);
        $this->newcomer = $this->person('member', 0);
        $this->admin = User::factory()->create()->assignRole('administrator');
        // The member has written enough to be trusted with details.
        $earlier = Conversations::start($this->group, null, $this->member, ['title' => 'Hello', 'body' => 'Hello all']);
        foreach (range(1, 3) as $i) {
            Conversations::reply($earlier, $this->member, "Another {$i}");
        }
        // What was queued while setting up is not what the tests look at.
        GroupNotice::query()->delete();
    }

    private function person(string $role, int $ageDays): User
    {
        $user = User::factory()->create(['created_at' => now()->subDays($ageDays)])->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function heldTopic(): GroupTopic
    {
        $this->actingAs($this->newcomer)->post('/groups/walkers/topics', ['title' => 'Cheap tickets', 'body' => self::PHONE])
            ->assertSessionHas('success')->assertSessionMissing('error');

        return GroupTopic::withoutGlobalScopes()->where('title', 'Cheap tickets')->sole();
    }

    public function test_a_new_accounts_post_with_a_phone_number_looks_normal_to_its_author(): void
    {
        $response = $this->actingAs($this->newcomer)->post('/groups/walkers/topics', ['title' => 'Cheap tickets', 'body' => self::PHONE]);
        $topic = GroupTopic::withoutGlobalScopes()->where('title', 'Cheap tickets')->sole();

        // The same answer as for any topic that went up: its page and the usual message, nothing about review.
        $response->assertRedirect(route('groups.topics.show', ['walkers', $topic->uuid]))
            ->assertSessionHas('success', __('groups.done.topic_started'))->assertSessionMissing('error');
        $this->assertNotNull($topic->screened_at);
        $this->assertNull($topic->held_at, 'the group’s own hold is not used, so leaders’ counts do not change');

        $this->actingAs($this->newcomer)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('topic.title', 'Cheap tickets')->where('topic.waiting', false)->where('canReply', true));
        $this->actingAs($this->newcomer)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 2)->where('topics.0.title', 'Cheap tickets')->where('topics.0.waiting', false));
        $this->actingAs($this->newcomer)->get('/groups/walkers')->assertInertia(fn ($page) => $page->has('topics', 2));
    }

    public function test_no_one_else_can_see_or_be_told_of_a_held_topic(): void
    {
        $topic = $this->heldTopic();
        $hold = ContentHold::sole();
        $this->assertSame(['phone'], $hold->rules);
        $this->assertSame(ContentHold::PENDING, $hold->status);

        foreach ([$this->member, $this->owner, $this->admin] as $viewer) {
            $this->actingAs($viewer)->get("/groups/walkers/topics/{$topic->uuid}")->assertNotFound();
            $this->actingAs($viewer)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 1)->where('topics.0.title', 'Hello'));
            $this->actingAs($viewer)->get('/groups/walkers')->assertInertia(fn ($page) => $page->has('topics', 1));
            $this->actingAs($viewer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Hi'])->assertNotFound();
        }
        $this->actingAs($this->owner)->get('/groups/walkers/activity')->assertOk()
            ->assertInertia(fn ($page) => $page->where('items', fn ($items) => ! str_contains(json_encode($items), 'Cheap tickets')));

        // Not counted as waiting for the group's leaders, not mailed, not a sign of life.
        $this->assertSame(0, LeaderWaiting::held($this->group));
        $this->assertDatabaseCount('group_notices', 0);
        $this->assertArrayNotHasKey($this->newcomer->id, MemberActivity::lastSeen($this->group));
        $this->assertSame(0, GroupTopic::where('title', 'Cheap tickets')->count(), 'through the model, a held topic is not there for anyone but its author');
        $this->assertSame(2, GroupTopic::withoutGlobalScopes()->count());
        Notification::assertNothingSentTo($this->owner);
    }

    public function test_a_reply_to_a_normal_topic_is_held_without_moving_the_topic_or_telling_anyone(): void
    {
        $topic = Conversations::start($this->group, null, $this->member, ['title' => 'Parking', 'body' => 'Where?']);
        GroupNotice::query()->delete();
        $topic->forceFill(['last_post_at' => now()->subHour()])->save();
        $before = $topic->fresh()->last_post_at;

        $this->actingAs($this->newcomer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Text '.self::PHONE])
            ->assertSessionMissing('error')->assertSessionMissing('success');
        $reply = GroupReply::withoutGlobalScopes()->where('author_id', $this->newcomer->id)->sole();
        $this->assertNotNull($reply->screened_at);
        $this->assertEquals($before, $topic->fresh()->last_post_at);
        $this->assertDatabaseCount('group_notices', 0);

        $this->actingAs($this->newcomer)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page->has('replies', 1)->where('replies.0.waiting', false));
        foreach ([$this->member, $this->owner] as $viewer) {
            $this->actingAs($viewer)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page->has('replies', 0));
            $this->actingAs($viewer)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->where('topics', fn ($topics) => collect($topics)->firstWhere('title', 'Parking')['replies'] === 0));
        }
        $this->assertArrayNotHasKey($this->newcomer->id, MemberActivity::lastSeen($this->group));
        $this->assertSame([], TopicReads::unread($this->group, collect([$topic]), $this->member));
    }

    public function test_what_the_author_writes_in_their_own_held_topic_is_held_with_it_and_goes_up_with_it(): void
    {
        $topic = $this->heldTopic();
        $this->actingAs($this->newcomer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Anyone there?'])->assertSessionMissing('error');
        $reply = GroupReply::withoutGlobalScopes()->where('body', 'Anyone there?')->sole();
        $this->assertNotNull($reply->screened_at);
        $this->assertDatabaseCount('content_holds', 2);
        $this->assertSame(1, ContentHolds::queue()->count(), 'the reply has no row of its own to review');

        ContentHolds::approve(ContentHold::whereNull('parent_hold_id')->sole(), $this->admin);

        $this->assertNull($reply->fresh()->screened_at);
        $this->actingAs($this->member)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk()->assertInertia(fn ($page) => $page->has('replies', 1));
    }

    public function test_approving_puts_it_up_with_the_time_it_was_written_and_tells_the_group_then(): void
    {
        $topic = $this->heldTopic();
        $written = $topic->created_at;
        $this->travel(3)->hours();
        $this->assertSame(0, GroupNotice::count());

        ContentHolds::approve(ContentHold::sole(), $this->admin, 'Looks fine');

        $topic = GroupTopic::find($topic->id);
        $this->assertNull($topic->screened_at);
        $this->assertEquals($written->timestamp, $topic->created_at->timestamp, 'the written time is kept');
        $this->assertTrue($topic->last_post_at->gte(now()->subMinute()), 'it moves up the list at the time of approval');
        $this->assertSame(1, GroupNotice::where('kind', 'new_topic')->where('user_id', $this->owner->id)->count());
        $this->actingAs($this->member)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->actingAs($this->member)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 2)->where('topics.0.title', 'Cheap tickets'));

        $hold = ContentHold::sole();
        $this->assertSame(ContentHold::APPROVED, $hold->status);
        $this->assertSame($this->admin->id, $hold->reviewed_by);
        $entry = SafetyLog::where('action', 'hold_approved')->sole();
        $this->assertSame([$this->admin->id, $this->newcomer->id, $this->group->id, 'Looks fine'], [$entry->actor_id, $entry->person_id, $entry->community_group_id, $entry->note]);
    }

    public function test_an_approved_reply_keeps_its_place_and_notifies_the_topic_author(): void
    {
        $topic = Conversations::start($this->group, null, $this->member, ['title' => 'Parking', 'body' => 'Where?']);
        Conversations::reply($topic, $this->owner, 'Behind the library.');
        $this->actingAs($this->newcomer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'My shop: '.self::PHONE]);
        Conversations::reply($topic, $this->owner, 'Or the school.');

        ContentHolds::approve(ContentHold::sole(), $this->admin);

        $replies = Conversations::visible($topic->replies(), $this->group, $this->member, [])->orderBy('id')->pluck('body')->all();
        $this->assertSame(['Behind the library.', 'My shop: '.self::PHONE, 'Or the school.'], $replies, 'in the order written');
    }

    public function test_the_groups_own_rule_still_applies_when_a_reviewer_approves(): void
    {
        $this->group->update(['post_approval' => 'all']);
        $topic = $this->heldTopic();

        ContentHolds::approve(ContentHold::sole(), $this->admin);

        $topic = GroupTopic::withoutGlobalScopes()->find($topic->id);
        $this->assertNull($topic->screened_at);
        $this->assertNotNull($topic->held_at, 'it now waits for the group’s leaders, as any post in this group would');
        $this->assertSame('approval', $topic->held_reason);
        $this->assertSame(0, GroupNotice::count());
    }

    public function test_rejecting_keeps_it_hidden_from_all_but_the_author_who_is_told_nothing(): void
    {
        $topic = $this->heldTopic();

        ContentHolds::reject(ContentHold::sole(), $this->admin, 'A scam');

        $this->assertSame(ContentHold::REJECTED, ContentHold::sole()->status);
        $this->actingAs($this->newcomer)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->actingAs($this->member)->get("/groups/walkers/topics/{$topic->uuid}")->assertNotFound();
        $this->assertSame('new', TrustTier::for($this->newcomer), 'a rejection counts against the account');
        $this->assertSame(1, TrustTier::strikes($this->newcomer));
        $this->assertNull($this->newcomer->fresh()->suspended_at);
        $this->assertSame(1, SafetyLog::where('action', 'hold_rejected')->count());

        // Put back in the queue, then approved after all.
        ContentHolds::reopen(ContentHold::sole(), $this->admin);
        $this->assertSame(ContentHold::PENDING, ContentHold::sole()->status);
        ContentHolds::approve(ContentHold::sole(), $this->admin);
        $this->actingAs($this->member)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
    }

    public function test_rejecting_can_suspend_the_account(): void
    {
        $this->heldTopic();
        ContentHolds::reject(ContentHold::sole(), $this->admin, 'A scam', suspend: true);
        $this->assertNotNull($this->newcomer->fresh()->suspended_at);
        $this->assertSame(['hold_created', 'hold_rejected', 'account_suspended'], SafetyLog::orderBy('id')->pluck('action')->all());
    }

    public function test_an_account_past_a_day_with_three_posts_kept_is_not_held(): void
    {
        $this->actingAs($this->member)->post('/groups/walkers/topics', ['title' => 'Mine', 'body' => self::PHONE])->assertSessionHas('success');
        $this->assertNotNull(GroupTopic::where('title', 'Mine')->sole());
        $this->assertDatabaseCount('content_holds', 0);

        // Nor are leaders, administrators, or the same words from an ordinary account without a contact detail.
        $this->actingAs($this->owner)->post('/groups/walkers/topics', ['title' => 'Owner', 'body' => self::PHONE]);
        $this->actingAs($this->newcomer)->post('/groups/walkers/topics', ['title' => 'Plain', 'body' => 'Where do we park?']);
        $this->assertDatabaseCount('content_holds', 0);
        $this->assertSame(2, GroupNotice::where('kind', 'new_topic')->where('user_id', $this->owner->id)->count(), 'a topic by the member and the plain one by the newcomer');
    }

    public function test_poll_choices_are_read_too(): void
    {
        $topic = Conversations::start($this->group, null, $this->newcomer, ['title' => 'Vote', 'body' => 'Pick one', 'poll' => ['kind' => 'choice', 'multiple' => false, 'options' => [['label' => 'Call 760-555-1234'], ['label' => 'No']]]]);
        $this->assertNotNull(GroupTopic::withoutGlobalScopes()->find($topic->id)->screened_at);
    }

    public function test_deleting_the_account_takes_its_held_items_with_it(): void
    {
        $topic = $this->heldTopic();
        $this->actingAs($this->newcomer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'More']);

        app(AccountRemoval::class)->remove($this->newcomer);

        $this->assertSame(0, GroupTopic::withoutGlobalScopes()->where('title', 'Cheap tickets')->count());
        $this->assertSame(0, GroupReply::withoutGlobalScopes()->where('body', 'More')->count());
        $this->assertDatabaseCount('content_holds', 0);
    }

    public function test_reviewers_are_emailed_a_count_without_content_and_not_more_than_once_an_hour(): void
    {
        $this->heldTopic();
        Notification::assertSentTo($this->admin, ContentWaitingForReview::class, function (ContentWaitingForReview $mail) {
            $text = implode(' ', $mail->toMail($this->admin)->introLines);
            $this->assertStringNotContainsString('760', $text);
            $this->assertStringNotContainsString('Cheap', $text);
            $this->assertStringNotContainsString($this->newcomer->name, $text);

            return $mail->count === 1;
        });
        Notification::assertNotSentTo($this->owner, ContentWaitingForReview::class);
        Notification::assertNotSentTo($this->member, ContentWaitingForReview::class);

        // A second item soon after waits for the hourly message.
        $this->actingAs($this->newcomer)->post('/groups/walkers/topics', ['title' => 'More tickets', 'body' => self::PHONE]);
        Notification::assertSentToTimes($this->admin, ContentWaitingForReview::class, 1);
        $this->travel(61)->minutes();
        ContentHolds::tellReviewersHourly();
        Notification::assertSentToTimes($this->admin, ContentWaitingForReview::class, 2);
        ContentHolds::tellReviewersHourly();
        Notification::assertSentToTimes($this->admin, ContentWaitingForReview::class, 2);

        // Still waiting a day later: a reminder.
        $this->travel(25)->hours();
        ContentHolds::tellReviewersHourly();
        Notification::assertSentToTimes($this->admin, ContentWaitingForReview::class, 3);
    }

    public function test_an_empty_queue_sends_no_mail_and_a_decided_item_leaves_the_queue(): void
    {
        ContentHolds::tellReviewersHourly();
        Notification::assertNothingSent();
        $this->heldTopic();
        ContentHolds::approve(ContentHold::sole(), $this->admin);
        $this->assertSame(0, ContentHolds::queue()->where('status', 'pending')->count());
    }
}
