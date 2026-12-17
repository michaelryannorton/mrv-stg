<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\GroupDetails;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** What a person outside a group is told about it, and who gets the member view instead. */
class GroupDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // The gate is off, as it will be once the site opens, unless a test turns it on.
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident', 'editor'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create([
            'name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville', 'visibility' => 'public',
            'summary' => 'We walk.', 'description' => 'Walks by the river.', 'rules' => 'Bring water.', 'welcome_message' => 'The gate code is 4411.',
            'links' => [['label' => 'Our site', 'url' => 'https://walkers.example.org/']],
        ]);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, ?string $role = 'member'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function event(string $title, string $audience): void
    {
        GroupEvents::save($this->group, $this->owner, [
            'title' => $title, 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00',
            'audience' => $audience, 'place' => 'Town park', 'address' => '12 Hidden Lane', 'join_url' => 'https://video.example.org/room',
        ]);
    }

    public function test_a_group_is_public_unless_it_is_set_otherwise(): void
    {
        $group = CommunityGroup::create(['name' => 'New', 'slug' => 'new', 'status' => 'active']);

        $this->assertSame('public', $group->fresh()->visibility);
        $this->get('/groups/new')->assertOk();
    }

    public function test_invitation_governs_joining_and_not_seeing(): void
    {
        $outsider = $this->person('Nora New', null);

        $this->actingAs($outsider)->get('/groups')->assertInertia(fn (Assert $page) => $page->where('directory.0.name', 'Walkers'));
        $this->actingAs($outsider)->get('/groups/walkers')->assertOk()->assertInertia(fn (Assert $page) => $page->component('groups/public'));
        $this->assertNull($this->group->membershipFor($outsider));
    }

    public function test_a_visitor_sees_a_public_groups_page_and_no_member_matter(): void
    {
        $this->event('Ridge walk', 'public');
        $this->event('Planning night', 'group');

        $response = $this->get('/groups/walkers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')
            ->where('preview', null)
            ->where('group.name', 'Walkers')
            ->where('group.links.0.label', 'Our site')
            ->has('group.events', 1)
            ->where('group.events.0.title', 'Ridge walk')
            ->missing('members')
            ->missing('group.rules')
            ->missing('group.welcome'));

        foreach (['Olive Owner', '4411', 'Bring water', '12 Hidden Lane', 'video.example.org', 'Planning night', 'memberCount'] as $never) {
            $response->assertDontSee($never, false);
        }
    }

    public function test_a_listed_group_shows_its_name_description_and_city_only(): void
    {
        $this->group->update(['visibility' => 'listed']);
        $this->event('Ridge walk', 'public');

        $this->get('/groups/walkers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('group.name', 'Walkers')
            ->where('group.city', 'Victorville')
            ->where('group.events', null)
            ->where('group.links', [])
            ->where('group.picture', null)
            ->where('group.categories', []));
    }

    public function test_hidden_draft_and_archived_groups_are_not_there(): void
    {
        foreach ([['visibility' => 'hidden'], ['visibility' => 'public', 'status' => 'draft'], ['visibility' => 'public', 'status' => 'archived']] as $state) {
            $this->group->update($state);

            $this->get('/groups/walkers')->assertNotFound();
            $this->get('/groups')->assertOk()->assertInertia(fn (Assert $page) => $page->has('directory', 0));
        }
    }

    public function test_the_directory_lists_public_and_listed_groups_to_a_visitor(): void
    {
        CommunityGroup::create(['name' => 'Menders', 'slug' => 'menders', 'status' => 'active', 'visibility' => 'listed']);
        CommunityGroup::create(['name' => 'Quiet', 'slug' => 'quiet', 'status' => 'active', 'visibility' => 'hidden']);

        $this->get('/groups')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/index')
            ->where('member', false)
            ->has('directory', 2)
            ->where('directory.0.name', 'Menders')
            ->has('groups', 0)
            ->has('others', 0));
    }

    public function test_a_member_keeps_their_own_view_and_an_outsider_with_an_account_gets_the_public_one(): void
    {
        $this->group->update(['visibility' => 'hidden']);
        $this->actingAs($this->owner)->get('/groups')->assertInertia(fn (Assert $page) => $page->where('member', true)->has('groups', 1));
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->component('groups/show')->where('visibility', 'hidden'));

        $outsider = $this->person('Nora New', null);
        $this->actingAs($outsider)->get('/groups/walkers')->assertNotFound();

        $this->group->update(['visibility' => 'public']);
        $this->actingAs($outsider)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->component('groups/public'));
        $this->actingAs($outsider)->get('/groups')->assertInertia(fn (Assert $page) => $page->has('groups', 0)->has('directory', 1));
    }

    public function test_a_member_can_see_what_an_outsider_sees(): void
    {
        $this->group->update(['visibility' => 'hidden']);

        $this->actingAs($this->owner)->get('/groups/walkers?view=public')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')
            ->where('preview.visibility', 'hidden'));
        $this->actingAs($this->owner)->get('/groups?view=public')->assertInertia(fn (Assert $page) => $page
            ->where('preview', true)->where('member', false)->has('groups', 0)->has('directory', 0)->has('others', 0));

        // The preview is for people who may already see the group.
        $this->actingAs($this->person('Nora New', null))->get('/groups/walkers?view=public')->assertNotFound();
    }

    public function test_behind_the_gate_a_visitor_is_sent_to_sign_in_whether_or_not_the_group_exists(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/groups')->assertRedirect(route('login'));
        $this->get('/groups/walkers')->assertRedirect(route('login'));
        $this->get('/groups/no-such-group')->assertRedirect(route('login'));
    }

    public function test_switched_off_groups_are_not_there_for_a_visitor(): void
    {
        config(['groups.enabled' => false]);

        $this->get('/groups')->assertNotFound();
        $this->get('/groups/walkers')->assertNotFound();
    }

    public function test_the_fixed_group_addresses_are_not_taken_for_a_group(): void
    {
        foreach (['calendar', 'attendance', 'decisions', 'blocked', 'appeals'] as $word) {
            $this->get("/groups/{$word}")->assertRedirect(route('login'));
        }
    }

    public function test_the_terms_come_before_a_members_view_and_not_before_the_public_one(): void
    {
        config(['groups.terms_version' => 'next']);

        $this->actingAs($this->owner)->get('/groups/walkers')->assertRedirect('/groups/accept');
        $this->actingAs($this->owner)->get('/groups')->assertRedirect('/groups/accept');
        $this->actingAs($this->person('Nora New', null))->get('/groups')->assertOk();
    }

    public function test_the_menu_shows_groups_only_when_there_is_something_to_see(): void
    {
        $this->get('/groups')->assertInertia(fn (Assert $page) => $page->where('public_groups', true));
        $this->group->update(['visibility' => 'hidden']);
        $this->get('/groups')->assertInertia(fn (Assert $page) => $page->where('public_groups', false));
    }

    public function test_only_an_administrator_or_an_allowed_leader_sets_who_outside_sees_it(): void
    {
        $values = fn (string $visibility) => [...GroupDetails::formValues($this->group->fresh()), 'category_ids' => [], 'visibility' => $visibility];

        // An owner has no such power by default, in either direction.
        $this->actingAs($this->owner)->put('/groups/walkers/settings', $values('hidden'))->assertSessionHasErrors('visibility');
        $this->assertSame('public', $this->group->fresh()->visibility);
        $this->group->update(['visibility' => 'hidden']);
        $this->actingAs($this->owner)->put('/groups/walkers/settings', $values('public'))->assertSessionHasErrors('visibility');
        $this->assertSame('hidden', $this->group->fresh()->visibility);

        // Sending the value it already has, with other changes, is not a change of visibility.
        $this->actingAs($this->owner)->put('/groups/walkers/settings', [...$values('hidden'), 'summary' => 'We walk on Saturdays.'])->assertSessionHasNoErrors();
        $this->assertSame('We walk on Saturdays.', $this->group->fresh()->summary);

        // A leader the administrators allowed may.
        Permission::findOrCreate(GroupRules::SET_VISIBILITY);
        $this->owner->givePermissionTo(GroupRules::SET_VISIBILITY);
        $this->actingAs($this->owner)->put('/groups/walkers/settings', $values('listed'))->assertSessionHasNoErrors();
        $this->assertSame('listed', $this->group->fresh()->visibility);
        $this->actingAs($this->owner)->put('/groups/walkers/settings', $values('everyone'))->assertSessionHasErrors('visibility');

        // A member is not a leader, whatever they were given.
        $member = $this->person('Manny Member');
        $member->givePermissionTo(GroupRules::SET_VISIBILITY);
        $this->actingAs($member)->put('/groups/walkers/settings', ['visibility' => 'public'])->assertForbidden();
        $this->assertSame('listed', $this->group->fresh()->visibility);

        // An administrator may, with no permission given.
        $admin = User::factory()->create()->assignRole('administrator');
        Invitations::recordTerms($admin);
        $this->actingAs($admin)->put('/groups/walkers/settings', $values('public'))->assertSessionHasNoErrors();
        $this->assertSame('public', $this->group->fresh()->visibility);
    }

    public function test_a_co_organizer_is_held_to_the_same_rule_and_the_settings_screen_says_who_may_choose(): void
    {
        $co = $this->person('Cory Co', 'co_organizer');
        $this->actingAs($co)->get('/groups/walkers/settings')->assertInertia(fn (Assert $page) => $page->where('mayChooseVisibility', false));
        $this->actingAs($co)->put('/groups/walkers/settings', [...GroupDetails::formValues($this->group->fresh()), 'category_ids' => [], 'visibility' => 'hidden'])->assertSessionHasErrors('visibility');

        Permission::findOrCreate(GroupRules::SET_VISIBILITY);
        $co->givePermissionTo(GroupRules::SET_VISIBILITY);
        $this->actingAs($co->fresh())->get('/groups/walkers/settings')->assertInertia(fn (Assert $page) => $page->where('mayChooseVisibility', true));
        $this->assertFalse(GroupRules::for($this->group, $this->owner)->setsVisibility());
    }
}
