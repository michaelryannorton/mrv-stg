<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupPollOption;
use App\Models\GroupPollVote;
use App\Models\GroupReaction;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Reactions, polls and date polls. */
class GroupPollTest extends TestCase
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

    private function person(?string $role = null): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $poll */
    private function ask(User $author, array $poll, array $extra = [])
    {
        return $this->actingAs($author)->post('/groups/walkers/topics', ['title' => 'Which trail?', 'body' => '', 'poll' => $poll, ...$extra]);
    }

    private function trails(bool $multiple = false): array
    {
        return ['kind' => 'choice', 'multiple' => $multiple, 'options' => [['label' => 'River'], ['label' => 'Narrows']]];
    }

    private function url(GroupTopic $topic, string $end = ''): string
    {
        return "/groups/walkers/topics/{$topic->uuid}{$end}";
    }

    public function test_members_vote_change_and_withdraw_and_see_totals_only(): void
    {
        [$starter, $voter] = [$this->person('member'), $this->person('member')];
        $this->ask($starter, $this->trails())->assertSessionHas('success');
        $topic = GroupTopic::sole();
        [$river, $narrows] = $topic->pollOptions->pluck('id')->all();

        $this->actingAs($voter)->put($this->url($topic, '/vote'), ['options' => [$river, $narrows]])->assertSessionHasErrors('options');
        $this->actingAs($voter)->put($this->url($topic, '/vote'), ['options' => [$river]])->assertSessionHas('success');
        $this->actingAs($voter)->put($this->url($topic, '/vote'), ['options' => [$narrows]]);
        $this->actingAs($starter)->put($this->url($topic, '/vote'), ['options' => [$narrows]]);

        $this->actingAs($voter)->get($this->url($topic))->assertOk()->assertInertia(fn ($page) => $page
            ->where('poll.voters', 2)->where('poll.options.0.votes', 0)->where('poll.options.1.votes', 2)
            ->where('poll.mine', [$narrows])->where('poll.canVote', true)->where('poll.canEnd', false)
            ->missing('poll.options.1.names'));
        $this->actingAs($voter)->put($this->url($topic, '/vote'), ['options' => []]);
        $this->assertSame(1, GroupPollVote::count());
        $this->actingAs($voter)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->where('topics.0.poll', true));
    }

    public function test_a_choice_of_another_poll_is_refused_and_outsiders_cannot_vote(): void
    {
        $starter = $this->person('member');
        $this->ask($starter, $this->trails());
        $this->ask($starter, $this->trails());
        [$first, $second] = GroupTopic::orderBy('id')->get()->all();

        $this->actingAs($starter)->put($this->url($first, '/vote'), ['options' => [$second->pollOptions->first()->id]])
            ->assertSessionHasErrors('options.0');
        $this->actingAs($this->person())->put($this->url($first, '/vote'), ['options' => [$first->pollOptions->first()->id]])->assertNotFound();
        $this->assertSame(0, GroupPollVote::count());
    }

    public function test_only_the_starter_or_a_moderator_ends_voting(): void
    {
        [$starter, $other, $moderator] = [$this->person('member'), $this->person('member'), $this->person('moderator')];
        $this->ask($starter, $this->trails(true));
        $topic = GroupTopic::sole();
        $choice = $topic->pollOptions->first()->id;

        $this->actingAs($other)->put($this->url($topic, '/poll'), ['ended' => true])->assertForbidden();
        $this->actingAs($moderator)->put($this->url($topic, '/poll'), ['ended' => true])->assertRedirect();
        $this->actingAs($other)->put($this->url($topic, '/vote'), ['options' => [$choice]])->assertForbidden();
        $this->actingAs($starter)->put($this->url($topic, '/poll'), ['ended' => false])->assertRedirect();
        $this->actingAs($other)->put($this->url($topic, '/vote'), ['options' => [$choice]])->assertRedirect();
        $this->assertDatabaseHas('moderation_log', ['action' => 'poll_ended']);

        // Closing the topic ends voting as well.
        $this->actingAs($moderator)->put($this->url($topic), ['closed' => true]);
        $this->actingAs($other)->put($this->url($topic, '/vote'), ['options' => []])->assertForbidden();
    }

    public function test_a_poll_needs_two_different_choices_and_a_date_poll_dates_to_come(): void
    {
        $member = $this->person('member');

        $this->ask($member, ['kind' => 'choice', 'options' => [['label' => 'One']]])->assertSessionHasErrors('poll.options');
        $this->ask($member, ['kind' => 'choice', 'options' => [['label' => 'Same'], ['label' => 'same']]])
            ->assertSessionHasErrors('poll.options.0.label');
        $this->ask($member, ['kind' => 'date', 'options' => [['date' => now()->subWeek()->toDateString()], ['date' => now()->addWeek()->toDateString()]]])
            ->assertSessionHasErrors('poll.options.0.date');
        $next = now()->addWeek()->toDateString();
        $this->ask($member, ['kind' => 'date', 'options' => [['date' => $next, 'time' => '10:00'], ['date' => $next, 'time' => '10:00']]])
            ->assertSessionHasErrors('poll.options');
        $this->assertDatabaseCount('group_topics', 0);
        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'No poll', 'body' => ''])->assertSessionHasErrors('body');
    }

    public function test_a_date_poll_is_in_date_order_and_a_leader_schedules_from_it(): void
    {
        [$member, $owner] = [$this->person('member'), $this->person('owner')];
        $soon = now()->addWeek()->toDateString();
        $later = now()->addWeeks(2)->toDateString();
        $this->ask($member, ['kind' => 'date', 'options' => [['date' => $later], ['date' => $soon, 'time' => '10:00']]]);
        $topic = GroupTopic::sole();
        $first = $topic->pollOptions->first();

        $this->assertTrue($topic->poll_multiple);
        $this->assertSame($soon, $first->on_date->toDateString());
        $this->actingAs($member)->get($this->url($topic))->assertInertia(fn ($page) => $page->where('poll.options.0.scheduleUrl', null));
        $this->actingAs($owner)->get($this->url($topic))
            ->assertInertia(fn ($page) => $page->where('poll.options.0.scheduleUrl', route('groups.events.create', ['walkers', 'poll' => $first->id])));
        $this->actingAs($owner)->get("/groups/walkers/events/new?poll={$first->id}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('groups/events/form')->where('copy.title', 'Which trail?')->where('copy.date', $soon)->where('copy.start_time', '10:00'));
        $this->actingAs($member)->get("/groups/walkers/events/new?poll={$first->id}")->assertForbidden();
        $this->actingAs($owner)->get('/groups/walkers/events/new?poll=999999')->assertNotFound();
    }

    public function test_a_held_poll_is_not_voted_on_and_its_choices_are_read_by_filters_and_reports(): void
    {
        $this->group->update(['held_words' => 'casino']);
        [$starter, $other, $owner] = [$this->person('member'), $this->person('member'), $this->person('owner')];
        $this->ask($starter, ['kind' => 'choice', 'options' => [['label' => 'Casino'], ['label' => 'Park']]]);
        $topic = GroupTopic::sole();

        $this->assertSame('word', $topic->held_reason);
        $this->actingAs($other)->put($this->url($topic, '/vote'), ['options' => [$topic->pollOptions->first()->id]])->assertNotFound();
        $this->actingAs($starter)->put($this->url($topic, '/vote'), ['options' => [$topic->pollOptions->first()->id]])->assertForbidden();
        $this->actingAs($owner)->get('/groups/walkers/moderation')
            ->assertInertia(fn ($page) => $page->where('held.0.body', "- Casino\n- Park"));
        $this->actingAs($owner)->put("/groups/walkers/moderation/topics/{$topic->uuid}", ['approve' => true]);
        $this->actingAs($other)->post($this->url($topic, '/report'), ['category' => 'spam']);

        $this->assertSame("- Casino\n- Park", Report::sole()->snapshot['text']);
    }

    public function test_reactions_are_toggled_counted_and_off_for_a_paused_person(): void
    {
        [$writer, $reader, $moderator] = [$this->person('member'), $this->person('member'), $this->person('moderator')];
        $topic = Conversations::start($this->group, null, $writer, ['title' => 'Hello', 'body' => 'All']);
        $reply = Conversations::reply($topic, $writer, 'More');

        $this->actingAs($reader)->put($this->url($topic, '/reaction'), ['kind' => 'like', 'on' => true]);
        $this->actingAs($reader)->put($this->url($topic, '/reaction'), ['kind' => 'like', 'on' => true]);
        $this->actingAs($writer)->put($this->url($topic, '/reaction'), ['kind' => 'like', 'on' => true]);
        $this->actingAs($reader)->put($this->url($topic, "/replies/{$reply->id}/reaction"), ['kind' => 'thanks', 'on' => true]);
        $this->actingAs($reader)->put($this->url($topic, '/reaction'), ['kind' => 'angry', 'on' => true])->assertSessionHasErrors('kind');

        $this->actingAs($reader)->get($this->url($topic))->assertInertia(fn ($page) => $page->where('canReact', true)
            ->where('topic.reactions', [['kind' => 'like', 'count' => 2, 'mine' => true]])
            ->where('replies.0.reactions', [['kind' => 'thanks', 'count' => 1, 'mine' => true]]));
        $this->actingAs($reader)->put($this->url($topic, '/reaction'), ['kind' => 'like', 'on' => false]);
        $this->assertSame(2, GroupReaction::count());

        $place = $this->group->membershipFor($reader)->id;
        $this->actingAs($moderator)->post("/groups/walkers/moderation/members/{$place}", ['days' => 1]);
        $this->actingAs($reader)->put($this->url($topic, '/reaction'), ['kind' => 'love', 'on' => true])->assertForbidden();
        $this->actingAs($this->person())->put($this->url($topic, '/reaction'), ['kind' => 'love', 'on' => true])->assertNotFound();
    }

    public function test_votes_reactions_and_a_deleted_authors_choices_go_with_the_account(): void
    {
        [$starter, $other] = [$this->person('member'), $this->person('member')];
        $this->ask($starter, $this->trails());
        $topic = GroupTopic::sole();
        Conversations::reply($topic, $other, 'River');
        $this->actingAs($starter)->put($this->url($topic, '/vote'), ['options' => [$topic->pollOptions->first()->id]]);
        $this->actingAs($starter)->put($this->url($topic, '/reaction'), ['kind' => 'like', 'on' => true]);

        Conversations::forget($starter->id);
        $starter->delete();

        $this->assertNull($topic->refresh()->poll_kind);
        $this->assertSame(0, GroupPollOption::count());
        $this->assertSame(0, GroupPollVote::count());
        $this->assertSame(0, GroupReaction::count());
    }
}
