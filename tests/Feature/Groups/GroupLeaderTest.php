<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Groups\InviteCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupLeaderTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $co;

    private User $moderator;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->co, $this->moderator, $this->member] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->co, 'co_organizer');
        $this->group->appoint($this->moderator, 'moderator');
        $this->group->appoint($this->member, 'member');
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function seat(User $user): GroupMembership
    {
        return $this->group->memberships()->where('user_id', $user->id)->firstOrFail();
    }

    private function url(string $name, ?User $target = null): string
    {
        return route($name, $target ? ['walkers', $this->seat($target)->id] : ['walkers']);
    }

    public function test_only_leaders_see_the_member_screen_and_a_stranger_is_not_told_the_group_exists(): void
    {
        $this->actingAs($this->owner)->get($this->url('groups.members.index'))->assertOk();
        $this->actingAs($this->co)->get($this->url('groups.members.index'))->assertOk();
        $this->actingAs($this->moderator)->get($this->url('groups.members.index'))->assertForbidden();
        $this->actingAs($this->member)->get($this->url('groups.members.index'))->assertForbidden();
        $this->actingAs($this->person())->get($this->url('groups.members.index'))->assertNotFound();
    }

    public function test_the_owner_appoints_and_nobody_else_does(): void
    {
        $this->actingAs($this->co)->put($this->url('groups.members.update', $this->member), ['role' => 'moderator'])->assertForbidden();
        $this->actingAs($this->owner)->put($this->url('groups.members.update', $this->member), ['role' => 'moderator'])->assertRedirect();
        $this->assertSame('moderator', $this->seat($this->member)->role);
        $this->assertDatabaseHas('moderation_log', ['action' => 'role', 'target_user_id' => $this->member->id]);
    }

    public function test_ownership_is_not_given_by_changing_a_role(): void
    {
        $this->actingAs($this->owner)->put($this->url('groups.members.update', $this->co), ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->actingAs($this->person('administrator'))->put($this->url('groups.members.update', $this->owner), ['role' => 'member'])->assertForbidden();
        $this->assertSame('owner', $this->seat($this->owner)->role);
    }

    public function test_a_co_organizer_cannot_remove_the_owner_or_another_co_organizer(): void
    {
        $second = $this->person();
        $this->group->appoint($second, 'co_organizer');

        $this->actingAs($this->co)->delete($this->url('groups.members.remove', $this->owner))->assertForbidden();
        $this->actingAs($this->co)->post($this->url('groups.members.ban', $second))->assertForbidden();
        $this->actingAs($this->co)->delete($this->url('groups.members.remove', $this->member))->assertRedirect();
        $this->assertSame('removed', $this->seat($this->member)->status);
    }

    public function test_a_moderator_removes_members_only_where_the_group_allows_it(): void
    {
        $this->actingAs($this->moderator)->delete($this->url('groups.members.remove', $this->member))->assertForbidden();

        $this->group->update(['moderators_can_remove' => true]);
        $this->actingAs($this->moderator)->delete($this->url('groups.members.remove', $this->co))->assertForbidden();
        $this->actingAs($this->moderator)->delete($this->url('groups.members.remove', $this->member))->assertRedirect();
        $this->assertSame('removed', $this->seat($this->member)->status);
    }

    public function test_a_banned_person_stays_out_even_with_a_new_code(): void
    {
        $this->actingAs($this->owner)->post($this->url('groups.members.ban', $this->member))->assertRedirect();
        $this->actingAs($this->member)->get(route('groups.show', 'walkers'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->missing('members')->missing('messages')->missing('topics'));

        $code = app(Invitations::class)->code($this->group, $this->owner, 1, 7, 'member');
        $this->actingAs($this->member)->post(route('groups.join.store', $code), ['terms' => true, 'adult' => true]);

        $this->assertSame('banned', $this->seat($this->member)->status);
        $this->assertDatabaseHas('group_invitations', ['code_hash' => InviteCode::hash($code), 'uses' => 0]);
    }

    public function test_lifting_a_ban_does_not_put_the_person_back(): void
    {
        $this->group->end($this->seat($this->member), 'banned');

        $this->actingAs($this->moderator)->delete($this->url('groups.members.unban', $this->member))->assertForbidden();
        $this->actingAs($this->co)->delete($this->url('groups.members.unban', $this->member))->assertRedirect();

        $this->assertSame('removed', $this->seat($this->member)->status);
    }

    public function test_a_membership_from_another_group_is_not_found(): void
    {
        $other = CommunityGroup::create(['name' => 'Readers', 'slug' => 'readers', 'status' => 'active']);
        $stranger = $this->person();
        $seat = $other->appoint($stranger, 'member');

        $this->actingAs($this->owner)->delete(route('groups.members.remove', ['walkers', $seat->id]))->assertNotFound();
        $this->assertSame('active', $seat->fresh()->status);
    }

    public function test_a_member_leaves_and_the_owner_cannot(): void
    {
        $this->actingAs($this->member)->post($this->url('groups.leave'))->assertRedirect(route('groups.index'));
        $this->assertSame('left', $this->seat($this->member)->status);

        $this->actingAs($this->owner)->post($this->url('groups.leave'))->assertSessionHas('error');
        $this->assertSame('active', $this->seat($this->owner)->status);
    }

    public function test_ownership_moves_only_when_the_offer_is_accepted(): void
    {
        $this->actingAs($this->co)->post($this->url('groups.members.offer', $this->member))->assertForbidden();
        $this->actingAs($this->owner)->post($this->url('groups.members.offer', $this->member))->assertRedirect();
        $this->assertSame('owner', $this->seat($this->owner)->role);

        $this->actingAs($this->co)->post($this->url('groups.ownership.respond'), ['accept' => true])->assertForbidden();
        $this->actingAs($this->member)->get(route('groups.show', 'walkers'))
            ->assertInertia(fn (Assert $page) => $page->where('offeredToYou', true));
        $this->actingAs($this->member)->post($this->url('groups.ownership.respond'), ['accept' => true])->assertRedirect();

        $this->assertSame('owner', $this->seat($this->member)->role);
        $this->assertSame('co_organizer', $this->seat($this->owner)->role);
        $this->assertNull($this->group->fresh()->ownership_offered_to);
    }

    public function test_a_declined_or_withdrawn_offer_changes_nothing(): void
    {
        $this->actingAs($this->owner)->post($this->url('groups.members.offer', $this->member));
        $this->actingAs($this->member)->post($this->url('groups.ownership.respond'), ['accept' => false]);
        $this->assertSame('owner', $this->seat($this->owner)->role);

        $this->actingAs($this->owner)->post($this->url('groups.members.offer', $this->member));
        $this->actingAs($this->owner)->delete($this->url('groups.ownership.withdraw'));
        $this->actingAs($this->member)->post($this->url('groups.ownership.respond'), ['accept' => true])->assertForbidden();
    }

    public function test_an_offer_ends_when_the_person_it_was_made_to_leaves(): void
    {
        $this->actingAs($this->owner)->post($this->url('groups.members.offer', $this->member));
        $this->actingAs($this->member)->post($this->url('groups.leave'));

        $this->assertNull($this->group->fresh()->ownership_offered_to);
    }

    public function test_leaders_edit_the_page_but_not_its_name_or_status(): void
    {
        $this->actingAs($this->moderator)->get($this->url('groups.settings.edit'))->assertForbidden();
        $this->actingAs($this->co)->get($this->url('groups.settings.edit'))->assertOk();

        $this->actingAs($this->co)->put($this->url('groups.settings.update'), [
            'name' => 'Renamed', 'slug' => 'renamed', 'status' => 'draft', 'summary' => 'We walk.',
            'moderators_can_remove' => true,
            'links' => [['label' => 'Site', 'url' => 'https://example.org']],
        ])->assertRedirect();

        $group = $this->group->fresh();
        $this->assertSame(['Walkers', 'walkers', 'active', 'We walk.', true], [$group->name, $group->slug, $group->status, $group->summary, $group->moderators_can_remove]);
    }

    public function test_leaders_cannot_save_an_unsafe_link(): void
    {
        $this->actingAs($this->owner)->put($this->url('groups.settings.update'), ['links' => [['label' => 'x', 'url' => 'javascript:alert(1)']]])
            ->assertSessionHasErrors('links.0.url');
    }
}
