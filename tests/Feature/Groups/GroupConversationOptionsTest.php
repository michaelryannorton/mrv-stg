<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\GroupNotice;
use App\Models\GroupTopic;
use App\Models\GroupTopicSchedule;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Account\PersonalData;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\Invitations;
use App\Support\Groups\TopicSchedules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tags, history for new members, anonymous posting, writing to everyone, pins, scheduled topics, old event conversations, follow-ups and the activity feed. */
class GroupConversationOptionsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $mod;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner');
        $this->mod = $this->person('moderator');
        $this->ana = $this->person('member');
        $this->ben = $this->person('member');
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

    private function event(string $start = '+1 week'): Event
    {
        return Event::create([
            'uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'title' => 'Evening walk', 'slug' => 'evening-walk-'.Str::random(6),
            'start_at' => now()->modify($start), 'status' => 'scheduled', 'group_audience' => 'group',
        ]);
    }

    public function test_all_new_options_are_off_by_default(): void
    {
        $fresh = CommunityGroup::create(['name' => 'Fresh', 'slug' => 'fresh', 'status' => 'active'])->fresh();
        $this->assertNull($fresh->topic_tags);
        $this->assertFalse($fresh->require_topic_tag);
        $this->assertNull($fresh->history_days);
        $this->assertFalse($fresh->anonymous_posting);
        $this->assertSame('off', $fresh->everyone_mention);
    }

    public function test_leaders_set_the_rules_and_a_member_cannot(): void
    {
        $rules = ['post_approval' => 'off', 'event_topics' => 'members', 'slow_mode_minutes' => 0, 'held_words' => '', 'topic_tags' => "Parking\nGear", 'require_topic_tag' => true,
            'history_days' => '30', 'anonymous_posting' => true, 'everyone_mention' => 'leaders'];
        $this->actingAs($this->ana)->put('/groups/walkers/moderation/rules', $rules)->assertForbidden();
        $this->actingAs($this->owner)->put('/groups/walkers/moderation/rules', $rules)->assertSessionHasNoErrors();

        $group = $this->group->fresh();
        $this->assertSame(['Parking', 'Gear'], Conversations::tags($group));
        $this->assertSame(30, $group->history_days);
        $this->assertTrue($group->anonymous_posting);
        $this->actingAs($this->owner)->put('/groups/walkers/moderation/rules', [...$rules, 'history_days' => 'all', 'topic_tags' => implode("\n", range(1, 13))])->assertSessionHasErrors('topic_tags');
        $this->actingAs($this->owner)->put('/groups/walkers/moderation/rules', [...$rules, 'history_days' => 'all'])->assertSessionHasNoErrors();
        $this->assertNull($this->group->fresh()->history_days);
    }

    public function test_a_tag_must_be_one_of_the_groups_and_can_be_required(): void
    {
        $this->group->update(['topic_tags' => "Parking\nGear"]);
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'A', 'body' => 'b', 'tag' => 'Other'])->assertSessionHasErrors('tag');
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'A', 'body' => 'b', 'tag' => 'Gear'])->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'B', 'body' => 'b'])->assertSessionHasNoErrors();
        $this->group->update(['require_topic_tag' => true]);
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'C', 'body' => 'b'])->assertSessionHasErrors('tag');
        $this->assertSame(2, GroupTopic::count());

        $this->actingAs($this->ben)->get('/groups/walkers/topics?tag=Gear')->assertInertia(fn ($page) => $page->has('topics', 1)->where('topics.0.tag', 'Gear')->where('tag', 'Gear'));
        $this->actingAs($this->ben)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 2));
    }

    public function test_a_new_member_reads_only_the_history_the_group_allows(): void
    {
        $old = Conversations::start($this->group, null, $this->ana, ['title' => 'Old', 'body' => 'x']);
        $old->forceFill(['created_at' => now()->subDays(60)])->save();
        $pinned = Conversations::start($this->group, null, $this->ana, ['title' => 'Pinned old', 'body' => 'x']);
        $pinned->forceFill(['created_at' => now()->subDays(60), 'pinned_at' => now()])->save();
        $recent = Conversations::start($this->group, null, $this->ana, ['title' => 'Recent', 'body' => 'x']);
        $recent->forceFill(['created_at' => now()->subDays(10)])->save();
        $this->group->update(['history_days' => 30]);
        $this->group->memberships()->where('user_id', $this->ben->id)->update(['joined_at' => now()]);

        $this->actingAs($this->ben)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 2));
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$old->uuid}")->assertNotFound();
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$recent->uuid}")->assertOk();
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$pinned->uuid}")->assertOk();
        // Leaders and the writer are not held to it.
        $this->actingAs($this->mod)->get("/groups/walkers/topics/{$old->uuid}")->assertOk();
        $this->actingAs($this->ana)->get("/groups/walkers/topics/{$old->uuid}")->assertOk();

        $this->group->update(['history_days' => 0]);
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$recent->uuid}")->assertNotFound();
        $this->group->update(['history_days' => null]);
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$old->uuid}")->assertOk();
    }

    public function test_an_anonymous_post_shows_its_writer_only_to_moderators_and_the_writer(): void
    {
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'Quiet', 'body' => 'x', 'anonymous' => true]);
        $this->assertFalse(GroupTopic::sole()->anonymous, 'off by default, so the choice is ignored');

        $this->group->update(['anonymous_posting' => true]);
        $this->actingAs($this->ana)->post('/groups/walkers/topics', ['title' => 'Hidden', 'body' => 'x', 'anonymous' => true]);
        $topic = GroupTopic::where('title', 'Hidden')->firstOrFail();
        $this->assertTrue($topic->anonymous);
        $this->actingAs($this->ben)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'me too', 'anonymous' => true])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->actingAs($this->ben)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page
            ->where('topic.author', 'A member')->where('replies.0.author', __('groups.anonymous.you')));
        $this->actingAs($this->ana)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page
            ->where('topic.author', __('groups.anonymous.you'))->where('replies.0.author', 'A member'));
        $this->actingAs($this->mod)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn ($page) => $page
            ->where('topic.author', __('groups.anonymous.moderator_sees', ['name' => $this->ana->name]))
            ->where('replies.0.author', __('groups.anonymous.moderator_sees', ['name' => $this->ben->name])));
        $this->actingAs($this->ben)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->where('topics.0.author', 'A member'));
        $this->actingAs($this->ben)->get('/groups/walkers/activity')->assertInertia(function ($page) {
            $topic = collect($page->toArray()['props']['items'])->firstWhere('kind', 'topic');
            $this->assertSame('A member', $topic['who']);
        });

        // Those who moderate write under their own names.
        $this->actingAs($this->mod)->post('/groups/walkers/topics', ['title' => 'Named', 'body' => 'x', 'anonymous' => true]);
        $this->assertFalse(GroupTopic::where('title', 'Named')->firstOrFail()->anonymous);
    }

    public function test_everyone_is_written_to_only_where_allowed_by_leaders_and_once_a_day(): void
    {
        $topic = fn (User $by, string $title) => $this->actingAs($by)->post('/groups/walkers/topics', ['title' => $title, 'body' => 'Hello @everyone']);

        $topic($this->owner, 'Off');
        $this->assertSame(0, GroupNotice::where('kind', 'mention')->count());

        $this->group->update(['everyone_mention' => 'owners']);
        $topic($this->mod, 'Moderator');
        $topic($this->ana, 'Member');
        $this->assertSame(0, GroupNotice::where('kind', 'mention')->count());

        $topic($this->owner, 'Owner');
        $this->assertSame(3, GroupNotice::where('kind', 'mention')->count(), 'every member but the writer');
        $this->assertFalse(GroupNotice::where('kind', 'mention')->where('user_id', $this->owner->id)->exists());

        $topic($this->owner, 'Again today');
        $this->assertSame(3, GroupNotice::where('kind', 'mention')->count());

        CarbonImmutable::setTestNow('2026-12-16 13:00:00');
        $this->group->update(['everyone_mention' => 'leaders']);
        $topic($this->mod, 'Next day');
        $this->assertSame(6, GroupNotice::where('kind', 'mention')->count());
        $this->assertTrue(ModerationLog::where('action', 'everyone_mentioned')->exists());
    }

    public function test_the_owner_decides_whether_co_organizers_may_write_to_everyone(): void
    {
        $co = $this->person('co_organizer');
        $topic = fn (User $by, string $title) => $this->actingAs($by)->post('/groups/walkers/topics', ['title' => $title, 'body' => 'Hello @everyone']);
        $rules = fn (array $over = []) => [...['post_approval' => 'off', 'event_topics' => 'members', 'slow_mode_minutes' => 0, 'held_words' => '', 'topic_tags' => '',
            'require_topic_tag' => false, 'history_days' => 'all', 'anonymous_posting' => false, 'everyone_mention' => 'off'], ...$over];

        $this->actingAs($co)->put('/groups/walkers/moderation/rules', $rules(['everyone_mention' => 'owners']))->assertSessionHas('error', __('groups.refused.everyone_owner_only'));
        $this->assertSame('off', $this->group->fresh()->everyone_mention);

        $this->actingAs($this->owner)->put('/groups/walkers/moderation/rules', $rules(['everyone_mention' => 'owner']))->assertSessionHasNoErrors();
        $this->assertSame('owner', $this->group->fresh()->everyone_mention);

        $topic($co, 'Co-organizer');
        $this->assertSame(0, GroupNotice::where('kind', 'mention')->count());
        $topic($this->owner, 'Owner');
        $this->assertSame(4, GroupNotice::where('kind', 'mention')->count(), 'every member but the writer');

        $this->actingAs($co)->put('/groups/walkers/moderation/rules', $rules(['everyone_mention' => 'owner', 'slow_mode_minutes' => 5]))->assertSessionHasNoErrors();
        $fresh = $this->group->fresh();
        $this->assertSame(5, $fresh->slow_mode_minutes);
        $this->assertSame('owner', $fresh->everyone_mention, 'a co-organizer may save the other rules');

        $this->actingAs($co)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page->where('mayChooseEveryone', false));
        $this->actingAs($this->owner)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page->where('mayChooseEveryone', true));

        $this->actingAs($this->owner)->put('/groups/walkers/moderation/rules', $rules(['everyone_mention' => 'owners']))->assertSessionHasNoErrors();
        CarbonImmutable::setTestNow('2026-12-16 13:00:00');
        $topic($co, 'Allowed now');
        $this->assertSame(8, GroupNotice::where('kind', 'mention')->count());
    }

    public function test_a_mention_in_an_event_conversation_notifies_nobody(): void
    {
        $this->group->update(['everyone_mention' => 'leaders']);
        $event = $this->event();
        Conversations::start($this->group, $event, $this->owner, ['title' => 'About', 'body' => '@everyone']);
        $this->assertSame(0, GroupNotice::where('kind', 'mention')->count());
    }

    public function test_leaders_pin_announcements_and_events_up_to_three(): void
    {
        $messages = collect(range(1, 4))->map(fn ($i) => GroupMessages::send($this->group, $this->owner, null, ['subject' => "News {$i}", 'body' => 'b']))->filter();
        // The announcement limit is three a week, so there are three.
        $this->assertCount(3, $messages);
        $this->actingAs($this->ana)->put("/groups/walkers/messages/{$messages[0]->id}/pin", ['pinned' => true])->assertForbidden();
        $this->actingAs($this->owner)->put("/groups/walkers/messages/{$messages[0]->id}/pin", ['pinned' => true])->assertSessionHasNoErrors()->assertSessionHas('success', 'The announcement is pinned.');
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn ($page) => $page->where('messages.0.subject', 'News 1')->where('messages.0.pinned', true));

        $events = collect(range(1, 4))->map(fn () => $this->event());
        foreach ($events->take(3) as $event) {
            $this->actingAs($this->mod)->put("/groups/walkers/events/{$event->uuid}/pin", ['pinned' => true])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->mod)->put("/groups/walkers/events/{$events[3]->uuid}/pin", ['pinned' => true])->assertSessionHas('error');
        $this->actingAs($this->ana)->put("/groups/walkers/events/{$events[3]->uuid}/pin", ['pinned' => true])->assertForbidden();
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn ($page) => $page->has('pinnedEvents', 3));
        $this->actingAs($this->mod)->put("/groups/walkers/events/{$events[0]->uuid}/pin", ['pinned' => false]);
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn ($page) => $page->has('pinnedEvents', 2));
    }

    public function test_a_scheduled_topic_is_posted_at_its_time_and_repeats_until_its_last_day(): void
    {
        $this->actingAs($this->ana)->post('/groups/walkers/topics/scheduled', ['title' => 'X', 'body' => 'b', 'frequency' => 'once', 'first' => '2026-12-20T09:00'])->assertForbidden();
        $this->actingAs($this->mod)->post('/groups/walkers/topics/scheduled', ['title' => 'Too soon', 'body' => 'b', 'frequency' => 'once', 'first' => '2026-12-15T04:05'])->assertSessionHasErrors('first');
        $this->actingAs($this->mod)->post('/groups/walkers/topics/scheduled', ['title' => 'Weekly check-in', 'body' => 'How is everyone?', 'frequency' => 'weekly', 'first' => '2026-12-20T09:00', 'ends_on' => '2027-01-04'])->assertSessionHasNoErrors();

        $this->assertSame(0, TopicSchedules::publishDue());
        CarbonImmutable::setTestNow('2026-12-20 18:00:00');
        $this->assertSame(1, TopicSchedules::publishDue());
        $topic = GroupTopic::where('title', 'Weekly check-in')->sole();
        $this->assertSame($this->mod->id, $topic->author_id);

        CarbonImmutable::setTestNow('2026-12-27 18:00:00');
        $this->assertSame(1, TopicSchedules::publishDue());
        CarbonImmutable::setTestNow('2027-01-03 18:00:00');
        $this->assertSame(1, TopicSchedules::publishDue());
        $this->assertFalse(GroupTopicSchedule::sole()->active, 'the next one would be after the last day');
        CarbonImmutable::setTestNow('2027-01-10 18:00:00');
        $this->assertSame(0, TopicSchedules::publishDue());
        $this->assertSame(3, GroupTopic::where('title', 'Weekly check-in')->count());
    }

    public function test_a_missed_week_is_posted_once_and_a_schedule_stops_when_its_writer_stops_moderating(): void
    {
        $this->actingAs($this->mod)->post('/groups/walkers/topics/scheduled', ['title' => 'Weekly', 'body' => 'b', 'frequency' => 'weekly', 'first' => '2026-12-20T09:00']);
        CarbonImmutable::setTestNow('2027-01-12 18:00:00');
        $this->assertSame(1, TopicSchedules::publishDue());
        $this->assertTrue(GroupTopicSchedule::sole()->next_at->gt(now()));

        $this->group->appoint($this->mod, 'member');
        CarbonImmutable::setTestNow('2027-02-20 18:00:00');
        $this->assertSame(0, TopicSchedules::publishDue());
        $this->assertFalse(GroupTopicSchedule::sole()->active);
    }

    public function test_a_leader_takes_back_a_schedule_and_the_most_is_ten(): void
    {
        foreach (range(1, TopicSchedules::MOST) as $i) {
            $this->actingAs($this->owner)->post('/groups/walkers/topics/scheduled', ['title' => "T{$i}", 'body' => 'b', 'frequency' => 'once', 'first' => '2026-12-30T09:00'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->owner)->post('/groups/walkers/topics/scheduled', ['title' => 'One more', 'body' => 'b', 'frequency' => 'once', 'first' => '2026-12-30T09:00'])->assertSessionHas('error');
        $one = GroupTopicSchedule::first();
        $this->actingAs($this->mod)->delete("/groups/walkers/topics/scheduled/{$one->id}")->assertSessionHas('success');
        $this->assertFalse($one->fresh()->active);
        $this->actingAs($this->mod)->get('/groups/walkers/topics/scheduled')->assertInertia(fn ($page) => $page->has('schedules', TopicSchedules::MOST - 1));
    }

    public function test_an_event_conversation_closes_30_days_after_the_event_and_stays_open_if_reopened(): void
    {
        $old = $this->event('-40 days');
        $recent = $this->event('-10 days');
        $future = $this->event();
        $topics = collect([$old, $recent, $future])->map(fn ($e) => Conversations::start($this->group, $e, $this->owner, ['title' => 'T', 'body' => 'b']));

        $this->assertSame(1, TopicSchedules::archiveOld());
        $this->assertNotNull($topics[0]->fresh()->closed_at);
        $this->assertNull($topics[1]->fresh()->closed_at);
        $this->assertNull($topics[2]->fresh()->closed_at);

        $this->actingAs($this->mod)->put("/groups/walkers/topics/{$topics[0]->uuid}", ['closed' => false]);
        $this->assertNull($topics[0]->fresh()->closed_at);
        $this->assertSame(0, TopicSchedules::archiveOld(), 'a reopened one is not closed again');
        $this->assertNull($topics[0]->fresh()->closed_at);
    }

    public function test_a_follow_up_goes_to_those_who_came_within_two_weeks_of_the_event(): void
    {
        $event = $this->event('-2 days');
        foreach ([$this->ana, $this->ben] as $member) {
            $event->responses()->create(['user_id' => $member->id, 'answer' => 'going']);
        }
        EventCheckin::create(['event_id' => $event->id, 'user_id' => $this->ana->id]);

        $this->actingAs($this->ana)->get("/groups/walkers/events/{$event->uuid}/follow-up")->assertForbidden();
        $this->actingAs($this->owner)->get("/groups/walkers/events/{$event->uuid}/follow-up")->assertOk()->assertInertia(fn ($page) => $page->where('recipients', 1)->where('followUp', true));
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/follow-up", ['subject' => 'Thanks', 'body' => 'Good to see you.'])->assertSessionHasNoErrors();

        $this->assertSame([$this->ana->id], GroupNotice::where('kind', 'message')->pluck('user_id')->all());
        $this->assertTrue(ModerationLog::where('action', 'follow_up_sent')->exists());

        $this->actingAs($this->owner)->get("/groups/walkers/events/{$this->event('-20 days')->uuid}/follow-up")->assertNotFound();
        $this->actingAs($this->owner)->get("/groups/walkers/events/{$this->event('+3 days')->uuid}/follow-up")->assertNotFound();
    }

    public function test_with_no_check_ins_a_follow_up_goes_to_those_who_said_going(): void
    {
        $event = $this->event('-1 day');
        $event->responses()->create(['user_id' => $this->ben->id, 'answer' => 'going']);
        $event->responses()->create(['user_id' => $this->ana->id, 'answer' => 'interested']);
        $this->assertSame([$this->ben->id], GroupMessages::recipients($this->group, $event, $this->owner, 'attended'));
    }

    public function test_the_activity_feed_shows_members_what_they_may_open(): void
    {
        $topic = Conversations::start($this->group, null, $this->ana, ['title' => 'A topic', 'body' => 'x']);
        $event = $this->event();
        $private = $this->event();
        $private->settings()->create(['invite_only' => true]);
        GroupMessages::send($this->group, $this->owner, null, ['subject' => 'News', 'body' => 'b']);
        $this->group->update(['show_member_list' => true]);

        $this->actingAs($this->ben)->get('/groups/walkers/activity')->assertOk()->assertInertia(function ($page) {
            $page->has('items')->where('days', 30);
            $texts = collect($page->toArray()['props']['items'])->pluck('text')->all();
            $this->assertContains('A topic', $texts);
            $this->assertContains('News', $texts);
            $this->assertContains('Evening walk', $texts);
            $this->assertSame(1, collect($texts)->filter(fn ($t) => $t === 'Evening walk')->count(), 'the invite-only event is not shown');
        });
        $outsider = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($outsider);
        $this->actingAs($outsider)->get('/groups/walkers/activity')->assertNotFound();
        unset($topic, $event);
    }

    public function test_the_new_topic_data_is_in_the_download(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/topics/scheduled', ['title' => 'Mine', 'body' => 'b', 'frequency' => 'once', 'first' => '2026-12-30T09:00']);
        $data = PersonalData::for($this->owner);
        $this->assertCount(1, $data['scheduled_topics']);
    }
}
