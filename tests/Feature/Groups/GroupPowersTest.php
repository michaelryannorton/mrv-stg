<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\GrantablePermissions;
use App\Support\Groups\GroupDetails;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** An administrator gives and takes back the group powers from a person's screen under Users. */
class GroupPowersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $leader;

    private CommunityGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->admin = User::factory()->create()->assignRole('administrator');
        $this->leader = User::factory()->create(['name' => 'Olive Owner'])->assignRole('resident');
        Invitations::recordTerms($this->leader);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public', 'city' => 'Victorville']);
        $this->group->appoint($this->leader, 'owner');
    }

    private function save(User $actor, User $person, array $permissions)
    {
        return $this->actingAs($actor)->put(route('admin.users.permissions.update', $person->id), ['permissions' => $permissions]);
    }

    public function test_an_administrator_gives_and_takes_back_the_power_and_it_is_logged(): void
    {
        $this->assertFalse(Permission::where('name', GroupRules::SET_VISIBILITY)->exists());

        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($this->leader->fresh()->hasPermissionTo(GroupRules::SET_VISIBILITY));
        $this->assertSame(1, ModerationLog::where('action', 'permission_granted')->where('target_user_id', $this->leader->id)->where('actor_id', $this->admin->id)->whereNull('community_group_id')->where('note', GroupRules::SET_VISIBILITY)->count());

        // Saving the same thing again changes nothing and adds no entry.
        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY])->assertRedirect();
        $this->assertSame(1, ModerationLog::where('action', 'permission_granted')->count());

        $this->save($this->admin, $this->leader, [])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($this->leader->fresh()->hasPermissionTo(GroupRules::SET_VISIBILITY));
        $this->assertSame(1, ModerationLog::where('action', 'permission_revoked')->where('target_user_id', $this->leader->id)->count());
    }

    public function test_it_changes_what_the_leader_can_do_in_their_group(): void
    {
        $values = fn (string $visibility) => [...GroupDetails::formValues($this->group->fresh()), 'category_ids' => [], 'visibility' => $visibility];

        $this->actingAs($this->leader)->put('/groups/walkers/settings', $values('hidden'))->assertSessionHasErrors('visibility');

        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY]);
        $this->actingAs($this->leader->fresh())->put('/groups/walkers/settings', $values('hidden'))->assertSessionHasNoErrors();
        $this->assertSame('hidden', $this->group->fresh()->visibility);

        $this->save($this->admin, $this->leader, []);
        $this->actingAs($this->leader->fresh())->put('/groups/walkers/settings', $values('public'))->assertSessionHasErrors('visibility');
        $this->assertSame('hidden', $this->group->fresh()->visibility);
    }

    public function test_only_listed_names_are_taken_and_other_permissions_are_left_alone(): void
    {
        Permission::findOrCreate('channels.curate', 'web');
        $this->leader->givePermissionTo('channels.curate');

        $this->save($this->admin, $this->leader, ['channels.curate'])->assertSessionHasErrors('permissions.0');
        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY, GroupRules::SET_VISIBILITY])->assertSessionHasErrors('permissions.0');

        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY])->assertSessionHasNoErrors();
        $this->save($this->admin, $this->leader, [])->assertSessionHasNoErrors();
        $this->assertTrue($this->leader->fresh()->hasPermissionTo('channels.curate'));
    }

    public function test_only_an_administrator_may_and_an_administrator_account_is_not_managed(): void
    {
        $this->save($this->leader, $this->leader, [GroupRules::SET_VISIBILITY])->assertForbidden();
        $this->assertFalse(Permission::where('name', GroupRules::SET_VISIBILITY)->exists());

        $other = User::factory()->create()->assignRole('administrator');
        $this->save($this->admin, $other, [GroupRules::SET_VISIBILITY])->assertNotFound();
    }

    public function test_the_screen_shows_what_the_person_holds_and_which_groups_they_lead(): void
    {
        $member = User::factory()->create()->assignRole('resident');
        $this->group->appoint($member, 'member');
        $this->save($this->admin, $this->leader, [GroupRules::SET_VISIBILITY]);

        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->leader->id))->assertInertia(fn (Assert $page) => $page
            ->where('group_powers.granted', GrantablePermissions::NAMES)
            ->where('group_powers.leads.0.name', 'Walkers')
            ->where('group_powers.leads.0.role', 'Owner'));

        $this->actingAs($this->admin)->get(route('admin.users.edit', $member->id))->assertInertia(fn (Assert $page) => $page
            ->where('group_powers.granted', [])
            ->where('group_powers.leads', []));
    }
}
