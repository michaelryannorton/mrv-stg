<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\GroupTopic;
use App\Models\PostingLimitHit;
use App\Models\SafetyLog;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Groups\LeaderWaiting;
use App\Support\Safety\LimitHits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** An owner or co-organizer decides what the site holds from their group's people, and is shown who keeps reaching the posting limit. */
class LeaderViewsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private CommunityGroup $other;

    private User $owner;

    private User $moderator;

    private User $newcomer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->other = CommunityGroup::create(['name' => 'Riders', 'slug' => 'riders', 'status' => 'active']);
        $this->owner = $this->person('owner', 60);
        $this->moderator = $this->person('moderator', 60);
        $this->newcomer = $this->person('member', 0);
    }

    private function person(string $role, int $ageDays, ?CommunityGroup $group = null): User
    {
        $user = User::factory()->create(['created_at' => now()->subDays($ageDays)])->assignRole('resident');
        Invitations::recordTerms($user);
        ($group ?? $this->group)->appoint($user, $role);

        return $user;
    }

    private function holdATopic(): ContentHold
    {
        $this->actingAs($this->newcomer)->post('/groups/walkers/topics', ['title' => 'Cheap tickets', 'body' => 'Call 760-555-0142'])->assertSessionHasNoErrors();

        return ContentHold::firstOrFail();
    }

    public function test_the_owner_sees_and_approves_what_the_site_held_in_their_group(): void
    {
        $hold = $this->holdATopic();

        $this->actingAs($this->owner)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page
            ->has('siteHeld', 1)->where('siteHeld.0.text', fn ($text) => str_contains($text, '760-555-0142'))->where('siteHeld.0.author', $this->newcomer->name));
        $this->assertTrue(collect(LeaderWaiting::for($this->owner))->contains(fn ($row) => str_ends_with($row['key'], 'site-held')));

        $this->actingAs($this->owner)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => true])->assertSessionHasNoErrors();

        $this->assertSame(ContentHold::APPROVED, $hold->fresh()->status);
        $this->assertSame($this->owner->id, $hold->fresh()->reviewed_by);
        $this->assertNull(GroupTopic::firstOrFail()->screened_at);
        $this->assertSame(1, SafetyLog::where('action', 'hold_approved')->where('actor_id', $this->owner->id)->count());
    }

    public function test_a_leader_may_decline_and_a_moderator_a_member_and_another_group_may_not_see_it(): void
    {
        $hold = $this->holdATopic();

        $this->actingAs($this->moderator)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page->has('siteHeld', 0));
        $this->actingAs($this->moderator)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => true])->assertForbidden();
        $this->actingAs($this->newcomer)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => true])->assertForbidden();

        $rider = $this->person('owner', 60, $this->other);
        $this->actingAs($rider)->put("/groups/riders/moderation/site-holds/{$hold->id}", ['approve' => true])->assertNotFound();
        $this->actingAs($rider)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => true])->assertNotFound();

        $this->actingAs($this->owner)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => false])->assertSessionHasNoErrors();
        $this->assertSame(ContentHold::REJECTED, $hold->fresh()->status);
        $this->assertNotNull(GroupTopic::withoutGlobalScopes()->firstOrFail()->screened_at, 'it stays hidden');
        // A second decision finds nothing waiting.
        $this->actingAs($this->owner)->put("/groups/walkers/moderation/site-holds/{$hold->id}", ['approve' => true])->assertNotFound();
    }

    public function test_a_person_who_keeps_reaching_the_limit_is_shown_to_the_leaders_once_for_each_refusal(): void
    {
        $this->useRealPostingLimits();
        $person = $this->person('member', 60);
        for ($i = 0; $i < 12; $i++) {
            $this->actingAs($person)->post('/groups/walkers/topics', ['title' => "Topic $i", 'body' => "Something different to say, number $i of them"]);
        }
        $this->assertSame(1, PostingLimitHit::count(), 'the tries within one wait are one refusal');
        $this->assertCount(0, LimitHits::repeated($this->group));

        foreach ([1, 2] as $n) {
            PostingLimitHit::create(['user_id' => $person->id, 'community_group_id' => $this->group->id, 'kind' => 'topic'])
                ->forceFill(['created_at' => now()->subDays($n)])->save();
        }
        $this->actingAs($this->owner)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page
            ->has('repeated', 1)->where('repeated.0.name', $person->name)->where('repeated.0.hits', 3));
        $this->actingAs($this->moderator)->get('/groups/walkers/moderation')->assertInertia(fn ($page) => $page->has('repeated', 1));
        $this->assertTrue(collect(LeaderWaiting::for($this->owner))->contains(fn ($row) => str_ends_with($row['key'], 'limit-hits')));
        $this->actingAs($person)->get('/groups/walkers/moderation')->assertForbidden();

        PostingLimitHit::query()->update(['created_at' => now()->subDays(9)]);
        $this->assertCount(0, LimitHits::repeated($this->group), 'older refusals are not counted');
    }
}
