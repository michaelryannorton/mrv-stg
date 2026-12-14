<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupTermsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        // An account that existed before and was appointed by an administrator, so it never accepted anything.
        $this->leader = User::factory()->create()->assignRole('resident');
        $this->group->appoint($this->leader, 'owner');
    }

    public function test_a_person_accepts_the_terms_before_using_groups_and_returns_to_where_they_were_going(): void
    {
        $this->actingAs($this->leader)->get('/groups/walkers')->assertRedirect('/groups/accept');
        $this->get('/groups/accept')->assertInertia(fn (Assert $page) => $page->component('groups/accept'));
        $this->post('/groups/accept', ['adult' => true])->assertSessionHasErrors('terms');
        $this->post('/groups/accept', ['terms' => true])->assertSessionHasErrors('adult');
        $this->assertFalse(Invitations::hasAcceptedTerms($this->leader));

        $this->post('/groups/accept', ['adult' => true, 'terms' => true])->assertRedirect('/groups/walkers');
        $this->assertTrue(Invitations::hasAcceptedTerms($this->leader));
        $this->get('/groups/walkers')->assertOk();
    }

    public function test_nothing_is_done_before_accepting_and_new_terms_are_asked_for_again(): void
    {
        $this->actingAs($this->leader)->post('/groups/walkers/invitations', ['kind' => 'code', 'uses' => 1, 'days' => 7, 'role' => 'member'])
            ->assertRedirect('/groups/accept');
        $this->assertSame(0, $this->group->invitations()->count());

        Invitations::recordTerms($this->leader);
        $this->get('/groups')->assertOk();
        config(['groups.terms_version' => 'next']);
        $this->get('/groups')->assertRedirect('/groups/accept');
    }

    public function test_an_administrator_is_not_asked_and_help_and_settings_stay_open(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('administrator'))->get('/groups')->assertOk();
        $this->actingAs($this->leader)->get('/groups/help')->assertOk();
        $this->actingAs($this->leader)->get('/settings/profile')->assertOk();
    }

    public function test_help_is_for_members_and_the_leader_part_for_leaders(): void
    {
        $member = User::factory()->create()->assignRole('resident');
        $this->group->appoint($member, 'member');

        $this->actingAs($member)->get('/groups/help')->assertInertia(fn (Assert $page) => $page
            ->component('groups/help')->has('parts', 1)->where('parts.0.title', 'Groups'));
        $this->actingAs($this->leader)->get('/groups/help')->assertInertia(fn (Assert $page) => $page
            ->has('parts', 2)->where('parts.1.title', 'Leading a group'));
        // The whole manual stays closed to an account that came in through a group.
        $this->actingAs($member)->get('/manual')->assertRedirect('/groups');
    }
}
