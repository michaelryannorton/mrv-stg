<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupAppeal;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;
use App\Notifications\AppealReceived;
use App\Support\Groups\Conversations;
use App\Support\Groups\Invitations;
use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Held posts, filters, pauses and appeals. */
class GroupModerationTest extends TestCase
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

    private function write(User $author, string $title = 'Where do we park?', string $body = 'By the library?'): void
    {
        $this->actingAs($author)->post('/groups/walkers/topics', ['title' => $title, 'body' => $body]);
    }

    public function test_a_held_post_is_for_its_author_and_the_moderators_until_approved(): void
    {
        $this->group->update(['post_approval' => 'all']);
        [$writer, $other, $moderator] = [$this->person('member'), $this->person('member'), $this->person('moderator')];

        $this->write($writer);
        $topic = GroupTopic::sole();
        $this->assertSame('approval', $topic->held_reason);
        $url = "/groups/walkers/topics/{$topic->uuid}";

        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($other)->post("{$url}/report", ['category' => 'spam'])->assertNotFound();
        $this->actingAs($other)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 0));
        $this->actingAs($writer)->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('topic.waiting', true)->where('canReply', false));
        $this->actingAs($writer)->post("{$url}/replies", ['body' => 'Hi'])->assertForbidden();
        $this->actingAs($writer)->put("/groups/walkers/moderation/topics/{$topic->uuid}", ['approve' => true])->assertForbidden();
        $this->actingAs($moderator)->get('/groups/walkers')->assertInertia(fn ($page) => $page->where('manage.held', 1));
        $this->actingAs($moderator)->get('/groups/walkers/moderation')->assertOk()
            ->assertInertia(fn ($page) => $page->component('groups/moderation')->has('held', 1)->where('rules', null)->where('groupPause', null));

        $this->actingAs($moderator)->put("/groups/walkers/moderation/topics/{$topic->uuid}", ['approve' => true])->assertSessionHas('success');
        $this->actingAs($other)->get($url)->assertOk();
    }

    public function test_approval_for_new_members_ends_once_a_post_is_accepted(): void
    {
        $this->group->update(['post_approval' => 'new']);
        [$writer, $owner] = [$this->person('member'), $this->person('owner')];

        $this->write($writer, 'First');
        $first = GroupTopic::sole();
        $this->assertNotNull($first->held_at);
        $this->actingAs($owner)->put("/groups/walkers/moderation/topics/{$first->uuid}", ['approve' => true]);
        $this->write($writer, 'Second');

        $this->assertNull(GroupTopic::where('title', 'Second')->sole()->held_at);
    }

    public function test_a_refused_post_is_gone_and_does_not_count_as_accepted(): void
    {
        $this->group->update(['post_approval' => 'new']);
        [$writer, $other, $owner] = [$this->person('member'), $this->person('member'), $this->person('owner')];
        $topic = Conversations::start($this->group, null, $owner, ['title' => 'Hello', 'body' => 'All']);
        $reply = Conversations::reply($topic, $writer, 'Mine');

        $this->actingAs($other)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page->has('replies', 0));
        $this->actingAs($owner)->put("/groups/walkers/moderation/replies/{$reply->id}", ['approve' => false])->assertSessionHas('success');

        $this->assertNotNull($reply->refresh()->removed_at);
        $this->actingAs($writer)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page->has('replies', 0));
        $this->assertNotNull(Conversations::reply($topic, $writer, 'Again')->held_at);
    }

    public function test_listed_words_and_many_links_hold_a_post(): void
    {
        $this->group->update(['held_words' => "casino\nfree money"]);
        // The site's own check of new accounts for contact details is tested in ContentHoldTest; here it is off.
        config(['safety.contact.new_account_hours' => 0, 'safety.contact.new_account_posts' => 0]);
        SafetySettings::forget();
        [$writer, $owner] = [$this->person('member'), $this->person('owner')];

        $this->write($writer, 'Casinos of history');
        $this->write($writer, 'Win', 'Get FREE MONEY today');
        $this->write($writer, 'Fine', 'Nothing of the sort');

        $this->assertSame([null, 'word', null], GroupTopic::orderBy('id')->pluck('held_reason')->all());
        $newcomer = $this->person('member');
        $this->write($newcomer, 'Links', 'https://a.test https://b.test www.c.test');
        $this->assertSame('links', GroupTopic::where('title', 'Links')->sole()->held_reason);
        // Leaders are not held.
        $this->write($owner, 'Casino night', 'casino');
        $this->assertNull(GroupTopic::where('title', 'Casino night')->sole()->held_at);
    }

    public function test_slow_mode_makes_a_member_wait(): void
    {
        $this->group->update(['slow_mode_minutes' => 5]);
        [$writer, $owner] = [$this->person('member'), $this->person('owner')];

        $this->write($writer, 'One');
        $this->write($writer, 'Two');
        $this->assertDatabaseCount('group_topics', 1);
        $this->travel(6)->minutes();
        $this->write($writer, 'Three');
        $this->write($owner, 'Four');
        $this->write($owner, 'Five');

        $this->assertDatabaseCount('group_topics', 4);
    }

    public function test_hosts_only_applies_to_starting_a_topic_on_an_event(): void
    {
        $this->group->update(['event_topics' => 'hosts']);
        [$member, $owner] = [$this->person('member'), $this->person('owner')];
        $event = Event::create([
            'uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'title' => 'Walk', 'slug' => 'walk',
            'start_at' => now()->addWeek(), 'status' => 'scheduled', 'group_audience' => 'group',
        ]);

        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'Hi', 'body' => 'Hi', 'event' => $event->uuid])->assertForbidden();
        $this->actingAs($member)->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn ($page) => $page->where('conversation.canPost', false));
        $this->actingAs($owner)->post('/groups/walkers/topics', ['title' => 'Water', 'body' => 'Bring some', 'event' => $event->uuid]);
        $topic = GroupTopic::sole();
        $this->actingAs($member)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Will do'])->assertRedirect();

        $this->assertDatabaseCount('group_replies', 1);
    }

    public function test_pausing_a_member_and_who_may(): void
    {
        [$member, $moderator, $coOrganizer, $owner] = [
            $this->person('member'), $this->person('moderator'), $this->person('co_organizer'), $this->person('owner'),
        ];
        $place = fn (User $user) => $this->group->membershipFor($user)->id;

        $this->actingAs($member)->post("/groups/walkers/moderation/members/{$place($moderator)}", ['days' => 1])->assertForbidden();
        $this->actingAs($moderator)->post("/groups/walkers/moderation/members/{$place($coOrganizer)}", ['days' => 1])->assertForbidden();
        $this->actingAs($coOrganizer)->post("/groups/walkers/moderation/members/{$place($owner)}", ['days' => 1])->assertForbidden();
        $this->actingAs($moderator)->post("/groups/walkers/moderation/members/{$place($member)}", ['days' => 7])->assertSessionHas('success');

        $this->write($member);
        $this->assertDatabaseCount('group_topics', 0);
        $this->actingAs($member)->get('/groups/walkers/topics')
            ->assertInertia(fn ($page) => $page->where('canPost', false)->where('pausedNote', fn ($note) => str_contains($note, 'paused your posting')));
        $this->actingAs($member)->get('/groups/decisions')
            ->assertInertia(fn ($page) => $page->where('decisions.0.text', 'Length of the pause: 7 days'));
        $this->actingAs($moderator)->delete("/groups/walkers/moderation/members/{$place($member)}")->assertSessionHas('success');
        $this->write($member);
        $this->assertDatabaseCount('group_topics', 1);
    }

    public function test_pausing_the_group_stops_members_posting_and_new_members(): void
    {
        [$member, $moderator, $owner] = [$this->person('member'), $this->person('moderator'), $this->person('owner')];
        $invitations = app(Invitations::class);
        $code = $invitations->code($this->group, $owner, 5, 7, 'member');

        $this->actingAs($moderator)->put('/groups/walkers/moderation/pause', ['what' => 'posting', 'on' => true])->assertForbidden();
        $this->actingAs($owner)->put('/groups/walkers/moderation/pause', ['what' => 'posting', 'on' => true])->assertRedirect();
        $this->actingAs($owner)->put('/groups/walkers/moderation/pause', ['what' => 'joins', 'on' => true])->assertRedirect();

        $this->write($member);
        $this->assertDatabaseCount('group_topics', 0);
        $this->write($moderator);
        $this->assertDatabaseCount('group_topics', 1);

        $newcomer = $this->person();
        $this->actingAs($newcomer)->get("/join/{$code}")->assertInertia(fn ($page) => $page->where('state', 'paused'));
        $this->actingAs($newcomer)->post("/join/{$code}", ['adult' => true, 'terms' => true]);
        $this->assertNull($this->group->membershipFor($newcomer));
        $this->assertFalse($invitations->accept($invitations->usable($code), $newcomer));

        $this->actingAs($owner)->put('/groups/walkers/moderation/pause', ['what' => 'joins', 'on' => false]);
        $this->actingAs($newcomer)->post("/join/{$code}", ['adult' => true, 'terms' => true]);
        $this->assertNotNull($this->group->membershipFor($newcomer));
    }

    public function test_only_leaders_change_the_rules(): void
    {
        [$moderator, $owner] = [$this->person('moderator'), $this->person('owner')];
        $rules = ['post_approval' => 'all', 'event_topics' => 'hosts', 'slow_mode_minutes' => 5, 'held_words' => 'casino'];

        $this->actingAs($moderator)->put('/groups/walkers/moderation/rules', $rules)->assertForbidden();
        $this->actingAs($owner)->put('/groups/walkers/moderation/rules', $rules)->assertSessionHas('success');

        $this->assertSame('all', $this->group->refresh()->post_approval);
        $this->assertSame(1, ModerationLog::where('action', 'posting_rules_changed')->count());
    }

    public function test_a_removed_post_can_be_appealed_and_put_back_by_another_leader(): void
    {
        [$writer, $moderator, $coOrganizer, $owner] = [
            $this->person('member'), $this->person('moderator'), $this->person('co_organizer'), $this->person('owner'),
        ];
        $admin = $this->person(account: 'administrator');
        $topic = Conversations::start($this->group, null, $writer, ['title' => 'Mine', 'body' => 'Text']);
        $this->actingAs($moderator)->delete("/groups/walkers/topics/{$topic->uuid}");

        $this->actingAs($writer)->get('/groups/decisions')->assertInertia(fn ($page) => $page->component('groups/decisions')
            ->where('decisions.0.what', 'Your topic was removed')->where('decisions.0.text', 'Text')->where('decisions.0.canAppeal', true));
        $decision = ModerationLog::where('action', 'topic_removed')->sole();
        $this->actingAs($coOrganizer)->post("/groups/decisions/{$decision->id}", ['body' => 'No'])->assertNotFound();
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'It was on topic'])->assertSessionHas('success');
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Again'])->assertForbidden();
        Notification::assertSentTo($admin, AppealReceived::class);

        $appeal = GroupAppeal::sole();
        $this->actingAs($writer)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'overturned'])->assertNotFound();
        $this->actingAs($moderator)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'upheld'])->assertNotFound();
        $this->actingAs($coOrganizer)->get('/groups/appeals')->assertInertia(fn ($page) => $page->has('appeals', 1));
        $this->actingAs($coOrganizer)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'overturned'])->assertSessionHas('success');

        $this->assertNull($topic->refresh()->removed_at);
        $this->actingAs($coOrganizer)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'upheld'])->assertForbidden();
        $this->actingAs($writer)->get('/groups/decisions')
            ->assertInertia(fn ($page) => $page->where('decisions.0.status', 'The decision was undone')->where('decisions.0.canAppeal', false));
    }

    public function test_the_one_who_decided_does_not_hear_the_appeal_when_another_can(): void
    {
        [$writer, $coOrganizer, $owner] = [$this->person('member'), $this->person('co_organizer'), $this->person('owner')];
        $admin = $this->person(account: 'administrator');
        $topic = Conversations::start($this->group, null, $writer, ['title' => 'Mine', 'body' => 'Text']);
        $reply = Conversations::reply($topic, $writer, 'A reply');
        $this->actingAs($owner)->delete("/groups/walkers/topics/{$topic->uuid}/replies/{$reply->id}");
        $decision = ModerationLog::where('action', 'reply_removed')->sole();
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Why']);
        $appeal = GroupAppeal::sole();

        // The owner's own action is for an administrator.
        $this->actingAs($owner)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'upheld'])->assertNotFound();
        $this->actingAs($coOrganizer)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'upheld'])->assertNotFound();
        $this->actingAs($admin)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'upheld', 'note' => 'It stays'])->assertSessionHas('success');

        $this->assertNotNull($reply->refresh()->removed_at);
        $this->assertSame('upheld', $appeal->refresh()->status);
    }

    public function test_a_banned_person_can_appeal_and_be_taken_back(): void
    {
        [$writer, $coOrganizer] = [$this->person('member'), $this->person('co_organizer')];
        $this->person('owner');
        $admin = $this->person(account: 'administrator');
        $place = $this->group->membershipFor($writer)->id;
        $this->actingAs($coOrganizer)->post("/groups/walkers/members/{$place}/ban");

        $this->actingAs($writer)->get('/groups/walkers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->missing('members')->missing('messages')->missing('topics'));
        $decision = ModerationLog::where('action', 'banned')->sole();
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Please'])->assertSessionHas('success');
        $appeal = GroupAppeal::sole();
        $this->actingAs($admin)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'overturned'])->assertSessionHas('success');

        $this->actingAs($writer)->get('/groups/walkers')->assertOk();
        $this->assertSame('member', $this->group->membershipFor($writer)->role);
    }

    public function test_an_old_decision_cannot_be_appealed(): void
    {
        [$writer, $owner] = [$this->person('member'), $this->person('owner')];
        $topic = Conversations::start($this->group, null, $writer, ['title' => 'Mine', 'body' => 'Text']);
        $this->actingAs($owner)->delete("/groups/walkers/topics/{$topic->uuid}");
        $decision = ModerationLog::where('action', 'topic_removed')->sole();
        $this->travel(31)->days();

        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Late'])->assertForbidden();
        $this->assertDatabaseCount('group_appeals', 0);
        $this->assertSame(0, GroupReply::count());
    }
}
