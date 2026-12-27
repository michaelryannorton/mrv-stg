<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\Blocks;
use App\Support\Groups\Conversations;
use App\Support\Groups\EventInvites;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Topics and replies in a group and about its events. */
class GroupConversationTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
    }

    private function person(?string $role = null, string $account = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($account);
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function event(array $settings = [], string $status = 'scheduled'): Event
    {
        $event = Event::create([
            'uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'title' => 'Evening walk', 'slug' => 'evening-walk-'.Str::random(6),
            'start_at' => now()->addWeek(), 'status' => $status, 'group_audience' => 'group',
        ]);
        if ($settings !== []) {
            $event->settings()->create($settings);
        }

        return $event;
    }

    private function topic(User $author, ?Event $event = null, string $title = 'Where do we park?'): GroupTopic
    {
        return Conversations::start($this->group, $event, $author, ['title' => $title, 'body' => 'By the library?']);
    }

    public function test_a_member_asks_and_another_answers(): void
    {
        [$asker, $answerer] = [$this->person('member'), $this->person('member')];

        $this->actingAs($asker)->post('/groups/walkers/topics', ['title' => 'Where do we park?', 'body' => 'By the library?'])
            ->assertSessionHas('success');
        $topic = GroupTopic::sole();
        $this->actingAs($answerer)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Behind it.'])->assertRedirect();

        $this->actingAs($asker)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('groups/topics/show')
            ->where('topic.title', 'Where do we park?')
            ->where('replies.0.body', 'Behind it.')
            ->where('canReply', true)
            ->where('moderates', false));
        $this->actingAs($asker)->get('/groups/walkers')->assertInertia(fn ($page) => $page->where('topics.0.replies', 1));
        $this->actingAs($asker)->get('/groups/walkers/topics')->assertOk()
            ->assertInertia(fn ($page) => $page->component('groups/topics/index')->has('topics', 1)->where('canPost', true));
        Notification::assertNothingSent();
    }

    public function test_a_person_outside_the_group_can_neither_read_nor_write(): void
    {
        $member = $this->person('member');
        $topic = $this->topic($member);
        $reply = Conversations::reply($topic, $member, 'Behind it.');
        $outsider = $this->person();
        $base = "/groups/walkers/topics/{$topic->uuid}";

        $this->actingAs($outsider)->get('/groups/walkers/topics')->assertNotFound();
        $this->actingAs($outsider)->post('/groups/walkers/topics', ['title' => 'Hello', 'body' => 'Hello'])->assertNotFound();
        $this->actingAs($outsider)->get($base)->assertNotFound();
        $this->actingAs($outsider)->put($base, ['pinned' => true])->assertNotFound();
        $this->actingAs($outsider)->delete($base)->assertNotFound();
        $this->actingAs($outsider)->post("{$base}/report", ['category' => 'spam'])->assertNotFound();
        $this->actingAs($outsider)->post("{$base}/replies", ['body' => 'Hello'])->assertNotFound();
        $this->actingAs($outsider)->delete("{$base}/replies/{$reply->id}")->assertNotFound();
        $this->actingAs($outsider)->post("{$base}/replies/{$reply->id}/report", ['category' => 'spam'])->assertNotFound();

        $this->assertDatabaseCount('group_topics', 1);
        $this->assertDatabaseCount('group_replies', 1);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_a_topic_of_one_group_is_not_reached_through_another(): void
    {
        $topic = $this->topic($this->person('member'));
        $other = CommunityGroup::create(['name' => 'Readers', 'slug' => 'readers', 'status' => 'active']);
        $reader = $this->person();
        $other->appoint($reader, 'owner');

        $this->actingAs($reader)->get("/groups/readers/topics/{$topic->uuid}")->assertNotFound();
        $this->actingAs($reader)->delete("/groups/readers/topics/{$topic->uuid}")->assertNotFound();
    }

    public function test_an_invitation_only_event_keeps_its_conversation_to_those_asked(): void
    {
        [$owner, $asked, $other] = [$this->person('owner'), $this->person('member'), $this->person('member')];
        $event = $this->event(['invite_only' => true]);
        EventInvites::add($event, $owner, [$asked->id], false);
        $topic = $this->topic($asked, $event);

        $this->actingAs($asked)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->actingAs($other)->get("/groups/walkers/topics/{$topic->uuid}")->assertNotFound();
        $this->actingAs($other)->post('/groups/walkers/topics', ['title' => 'Hi', 'body' => 'Hi', 'event' => $event->uuid])->assertNotFound();
        $this->actingAs($other)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Hi'])->assertNotFound();
        // Nor is it listed with the group's own topics.
        $this->actingAs($other)->get('/groups/walkers')->assertInertia(fn ($page) => $page->has('topics', 0));
    }

    public function test_an_event_has_a_conversation_and_a_draft_does_not(): void
    {
        [$owner, $member] = [$this->person('owner'), $this->person('member')];
        $event = $this->event();

        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'Bring water?', 'body' => 'How much?', 'event' => $event->uuid]);
        $this->actingAs($member)->get("/groups/walkers/events/{$event->uuid}")
            ->assertInertia(fn ($page) => $page->where('conversation.topics.0.title', 'Bring water?')->where('conversation.canPost', true));

        $draft = $this->event(status: 'draft');
        $this->actingAs($owner)->get("/groups/walkers/events/{$draft->uuid}")->assertInertia(fn ($page) => $page->where('conversation', null));
        $this->actingAs($owner)->post('/groups/walkers/topics', ['title' => 'Hi', 'body' => 'Hi', 'event' => $draft->uuid])->assertNotFound();
    }

    public function test_an_archived_group_is_read_only(): void
    {
        $member = $this->person('member');
        $topic = $this->topic($member);
        $this->group->update(['status' => 'archived']);

        $this->actingAs($member)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page->where('canReply', false));
        $this->actingAs($member)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Hi'])->assertForbidden();
        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'Hi', 'body' => 'Hi'])->assertForbidden();
    }

    public function test_leaders_pin_and_close_and_members_do_not(): void
    {
        [$owner, $member] = [$this->person('owner'), $this->person('member')];
        $older = $this->topic($member, title: 'Older');
        $this->travel(1)->minutes();
        $this->topic($member, title: 'Newer');
        $base = "/groups/walkers/topics/{$older->uuid}";

        $this->actingAs($member)->put($base, ['closed' => true])->assertForbidden();
        $this->actingAs($owner)->put($base, ['pinned' => true, 'closed' => true])->assertRedirect()->assertSessionHas('success', 'The topic is closed.');

        $this->actingAs($member)->get('/groups/walkers/topics')
            ->assertInertia(fn ($page) => $page->where('topics.0.title', 'Older')->where('topics.0.pinned', true)->where('topics.0.closed', true));
        $this->actingAs($member)->post("{$base}/replies", ['body' => 'Hi'])->assertForbidden();
        $this->assertSame(['topic_pinned', 'topic_closed'], ModerationLog::orderBy('id')->pluck('action')->all());
    }

    public function test_who_may_take_a_post_down(): void
    {
        $owner = $this->person('owner');
        $moderator = $this->person('moderator');
        [$writer, $other] = [$this->person('member'), $this->person('member')];
        $topic = $this->topic($writer);
        $base = "/groups/walkers/topics/{$topic->uuid}";
        $byWriter = Conversations::reply($topic, $writer, 'Mine');
        $byOwner = Conversations::reply($topic, $owner, 'From the owner');

        $this->actingAs($other)->delete("{$base}/replies/{$byWriter->id}")->assertForbidden();
        $this->actingAs($other)->delete($base)->assertForbidden();
        $this->actingAs($moderator)->delete("{$base}/replies/{$byOwner->id}")->assertForbidden();
        $this->actingAs($moderator)->delete("{$base}/replies/{$byWriter->id}")->assertRedirect();
        $this->assertNotNull($byWriter->refresh()->removed_at);
        $this->actingAs($writer)->delete($base)->assertRedirect('/groups/walkers/topics');
        $this->actingAs($writer)->get($base)->assertNotFound();
        // Taking down one's own is not a moderation entry.
        $this->assertSame(['reply_removed'], ModerationLog::pluck('action')->all());
    }

    public function test_people_blocked_either_way_do_not_see_each_other(): void
    {
        [$a, $b, $c] = [$this->person('member'), $this->person('member'), $this->person('member')];
        $byA = $this->topic($a, title: 'From A');
        $byC = $this->topic($c, title: 'From C');
        Conversations::reply($byC, $a, 'A answers');
        Blocks::add($b, $a->id);

        $this->actingAs($b)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 1)->where('topics.0.replies', 0));
        $this->actingAs($b)->get("/groups/walkers/topics/{$byA->uuid}")->assertNotFound();
        $this->actingAs($b)->post("/groups/walkers/topics/{$byA->uuid}/replies", ['body' => 'Hi'])->assertNotFound();
        $this->actingAs($b)->get("/groups/walkers/topics/{$byC->uuid}")->assertInertia(fn ($page) => $page->has('replies', 0));
        // The one blocked does not see the other either.
        $byB = $this->topic($b, title: 'From B');
        $this->actingAs($a)->get("/groups/walkers/topics/{$byB->uuid}")->assertNotFound();
    }

    public function test_a_report_about_a_member_reaches_leaders_and_one_about_a_leader_does_not(): void
    {
        [$owner, $writer, $reporter, $second] = [$this->person('owner'), $this->person('member'), $this->person('member'), $this->person('member')];
        $admin = $this->person(account: 'administrator');
        $topic = $this->topic($writer);
        $byOwner = Conversations::reply($topic, $owner, 'From the owner');
        $base = "/groups/walkers/topics/{$topic->uuid}";

        $this->actingAs($writer)->post("{$base}/report", ['category' => 'spam'])->assertForbidden();
        $this->actingAs($reporter)->post("{$base}/report", ['category' => 'spam'])->assertSessionHas('success');
        // Whoever reported the conversation no longer sees it, so a second person reports the reply.
        $this->actingAs($reporter)->post("{$base}/replies/{$byOwner->id}/report", ['category' => 'harassment'])->assertNotFound();
        $this->actingAs($second)->post("{$base}/replies/{$byOwner->id}/report", ['category' => 'harassment'])->assertSessionHas('success');

        [$aboutTopic, $aboutReply] = Report::orderBy('id')->get()->all();
        $this->assertFalse($aboutTopic->admin_only);
        $this->assertTrue($aboutReply->admin_only);
        $this->assertSame('By the library?', $aboutTopic->snapshot['text']);
        $this->actingAs($owner)->get('/groups/walkers/reports')->assertInertia(fn ($page) => $page->has('reports', 1)
            ->where('reports.0.url', route('groups.topics.show', ['walkers', $topic->uuid])));

        $this->actingAs($admin)->get("/admin/reports/{$aboutReply->id}")->assertInertia(fn ($page) => $page->where('canRemovePost', true));
        $this->actingAs($admin)->put("/admin/reports/{$aboutReply->id}", ['status' => 'open', 'action' => 'remove_post'])->assertSessionHas('success');
        $this->assertNotNull($byOwner->refresh()->removed_at);
        $this->assertSame('actioned', $aboutReply->refresh()->status);
        $this->assertContains('reply_removed', ModerationLog::where('report_id', $aboutReply->id)->pluck('action')->all());
        $this->actingAs($admin)->put("/admin/reports/{$aboutTopic->id}", ['status' => 'open', 'action' => 'remove_post'])->assertSessionHas('success');
        $this->assertNotNull($topic->refresh()->removed_at);
        // The copy taken when it was reported stays.
        $this->assertSame('By the library?', $aboutTopic->refresh()->snapshot['text']);
    }

    public function test_a_person_cannot_post_without_end(): void
    {
        $this->useRealPostingLimits();
        $member = $this->person('member');
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($member)->post('/groups/walkers/topics', ['title' => "Topic {$i}", 'body' => 'Hi']);
        }

        // A new account may start one at once, and then has to wait; the rest is in PostingLimitsTest.
        $this->assertDatabaseCount('group_topics', 1);
        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'One more', 'body' => 'Hi'])->assertSessionHas('error');
    }

    public function test_deleting_an_account_takes_its_posts_with_it(): void
    {
        [$leaving, $staying] = [$this->person('member'), $this->person('member')];
        $alone = $this->topic($leaving, title: 'Nobody answered');
        $answered = $this->topic($leaving, title: 'Answered');
        Conversations::reply($answered, $staying, 'Yes');
        $theirs = $this->topic($staying, title: 'Theirs');
        Conversations::reply($theirs, $leaving, 'Me too');

        app(AccountRemoval::class)->remove($leaving);

        $this->assertNull(GroupTopic::find($alone->id));
        $this->assertNull($answered->refresh()->body);
        $this->assertNull($answered->author_id);
        $this->assertSame(['Yes'], GroupReply::pluck('body')->all());
        $this->actingAs($staying)->get("/groups/walkers/topics/{$answered->uuid}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('topic.body', null)->where('topic.canReport', false));
    }
}
