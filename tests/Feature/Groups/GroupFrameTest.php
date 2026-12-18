<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupQuestion;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The header and tabs shared by a group's screens. */
class GroupFrameTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['groups.enabled' => true]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->member] = [$this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->member, 'member');
        GroupQuestion::create(['community_group_id' => $this->group->id, 'user_id' => $this->person()->id, 'body' => 'Where?']);
    }

    private function person(): User
    {
        $user = User::factory()->create();
        $user->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    public function test_a_leader_is_given_the_manage_tab_and_what_waits(): void
    {
        foreach (['/groups/walkers', '/groups/walkers/members', '/groups/walkers/topics', '/groups/walkers/photos'] as $address) {
            $this->actingAs($this->owner)->get($address)->assertInertia(fn (Assert $page) => $page
                ->where('groupFrame.name', 'Walkers')->where('groupFrame.memberCount', 2)->where('groupFrame.manages', true)
                ->where('groupFrame.waiting.questions', 1)->whereNot('groupFrame.scheduleUrl', null));
        }
    }

    public function test_a_member_is_given_no_leader_tools_or_counts(): void
    {
        $this->actingAs($this->member)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->where('groupFrame.manages', false)->where('groupFrame.waiting', ['held' => 0, 'reports' => 0, 'questions' => 0, 'joins' => 0])
            ->where('groupFrame.scheduleUrl', null)->where('groupFrame.announceUrl', null));
    }

    public function test_a_person_outside_the_group_is_given_nothing(): void
    {
        $this->actingAs($this->person())->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->where('groupFrame', null));
        $this->actingAs($this->owner)->get('/groups')->assertInertia(fn (Assert $page) => $page->where('groupFrame', null));
    }
}
