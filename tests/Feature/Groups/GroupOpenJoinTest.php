<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupNotice;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** A person with an account joining a Public group that lets people join on their own, and who sets that. */
class GroupOpenJoinTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create([
            'name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public', 'admission' => 'open',
            'rules' => 'Bring water.', 'welcome_message' => 'Glad you came.',
        ]);
        $this->owner = $this->person('Olive Owner', 'owner');
        $this->admin = User::factory()->create()->assignRole('administrator');
    }

    private function person(string $name = 'Newcomer', ?string $role = null, bool $terms = true): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole('resident');
        if ($terms) {
            Invitations::recordTerms($user);
        }
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function membershipStatus(User $user): ?string
    {
        return $this->group->memberships()->where('user_id', $user->id)->value('status');
    }

    public function test_existing_groups_stay_by_invitation_and_a_new_group_is_by_invitation_unless_set(): void
    {
        $group = CommunityGroup::create(['name' => 'Plain', 'slug' => 'plain', 'status' => 'active']);

        $this->assertSame('invitation', $group->fresh()->admission);
        $this->assertFalse($group->fresh()->takesOpenJoins());
        $this->assertTrue($this->group->fresh()->takesOpenJoins());
    }

    public function test_the_migration_renames_the_permission_in_place_and_keeps_its_holders(): void
    {
        $user = $this->person('Holder');
        Permission::findOrCreate('groups.set-visibility', 'web');
        $user->givePermissionTo('groups.set-visibility');
        $migration = require base_path('database/migrations/2026_12_17_000001_add_group_admission.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('community_groups', 'admission'));
        $migration->up();

        $this->assertTrue(Schema::hasColumn('community_groups', 'admission'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse(Permission::where('name', 'groups.set-visibility')->exists());
        $this->assertTrue($user->fresh()->hasPermissionTo(GroupRules::SET_ACCESS));
    }

    public function test_the_public_page_says_what_each_visitor_may_do(): void
    {
        $this->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->component('groups/public')->where('joining', 'sign-in'));
        $this->actingAs($this->person())->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->where('joining', 'join'));
        $this->actingAs($this->owner)->get('/groups/walkers?view=public')->assertInertia(fn (Assert $p) => $p->where('joining', 'preview'));

        $this->group->update(['joins_paused_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->where('joining', 'closed'));
        $this->actingAs($this->person('Another'))->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->where('joining', 'closed'));

        $this->group->update(['joins_paused_at' => null, 'admission' => 'invitation']);
        $this->actingAs($this->person('Third'))->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->where('joining', null));
    }

    public function test_a_removed_or_banned_person_is_told_what_a_paused_group_says_and_nothing_more(): void
    {
        $removed = $this->person('Removed', 'member');
        $this->group->end($this->group->memberships()->where('user_id', $removed->id)->first(), 'removed');
        $banned = $this->person('Banned');
        $this->group->block($banned);

        foreach ([$removed, $banned] as $user) {
            $this->actingAs($user)->get('/groups/walkers')->assertInertia(fn (Assert $p) => $p->where('joining', 'closed'));
            $this->actingAs($user)->get('/groups/walkers/join')->assertRedirect('/groups/walkers')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
            $this->actingAs($user)->post('/groups/walkers/join')->assertRedirect('/groups/walkers')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
        }
        $this->assertSame('removed', $this->membershipStatus($removed));
        $this->assertSame('banned', $this->membershipStatus($banned));
    }

    public function test_the_join_page_shows_the_rules_and_joining_is_a_second_step(): void
    {
        $person = $this->person();

        $this->actingAs($person)->get('/groups/walkers/join')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('groups/join/open')->where('slug', 'walkers')->where('needsTerms', false)->where('group.name', 'Walkers')->has('group.rules'));
        $this->assertNull($this->membershipStatus($person));

        $this->actingAs($person)->post('/groups/walkers/join')->assertRedirect('/groups/walkers')->assertSessionHas('success');
        $this->assertSame('active', $this->membershipStatus($person));
        $this->assertSame('member', $this->group->memberships()->where('user_id', $person->id)->value('role'));
    }

    public function test_joining_queues_the_welcome_once_and_sends_nothing_to_the_leaders(): void
    {
        $person = $this->person();

        $this->actingAs($person)->post('/groups/walkers/join');
        $this->actingAs($person)->post('/groups/walkers/join')->assertRedirect('/groups/walkers');

        $this->assertSame(1, GroupNotice::where('user_id', $person->id)->where('kind', 'welcome')->count());
        $this->assertSame(0, GroupNotice::where('user_id', $this->owner->id)->count());
        $this->assertSame(1, $this->group->memberships()->where('user_id', $person->id)->count());
    }

    public function test_a_person_who_has_not_accepted_the_terms_ticks_them_to_join(): void
    {
        $person = $this->person('New', null, terms: false);

        $this->actingAs($person)->get('/groups/walkers/join')->assertInertia(fn (Assert $p) => $p->where('needsTerms', true));
        $this->actingAs($person)->post('/groups/walkers/join')->assertSessionHasErrors(['adult', 'terms']);
        $this->assertNull($this->membershipStatus($person));

        $this->actingAs($person)->post('/groups/walkers/join', ['adult' => true, 'terms' => true])->assertSessionHasNoErrors();
        $this->assertSame('active', $this->membershipStatus($person));
        $this->assertTrue(Invitations::hasAcceptedTerms($person));
    }

    public function test_a_person_who_left_may_join_again_and_one_who_was_removed_may_not(): void
    {
        $left = $this->person('Left', 'member');
        $this->group->end($this->group->memberships()->where('user_id', $left->id)->first(), 'left');
        $removed = $this->person('Removed', 'member');
        $this->group->end($this->group->memberships()->where('user_id', $removed->id)->first(), 'removed');

        $this->actingAs($left)->post('/groups/walkers/join')->assertSessionHas('success');
        $this->actingAs($removed)->post('/groups/walkers/join')->assertSessionHas('error');

        $this->assertSame('active', $this->membershipStatus($left));
        $this->assertSame('removed', $this->membershipStatus($removed));
    }

    public function test_every_other_state_of_the_group_refuses(): void
    {
        $cases = [
            'by invitation' => ['admission' => 'invitation'],
            'paused' => ['joins_paused_at' => now()],
            'listed only' => ['visibility' => 'listed'],
        ];
        foreach ($cases as $label => $change) {
            $this->group->update($change);
            $person = $this->person($label);

            $this->actingAs($person)->get('/groups/walkers/join')->assertRedirect('/groups/walkers');
            $this->actingAs($person)->post('/groups/walkers/join')->assertRedirect('/groups/walkers')->assertSessionHas('error');
            $this->assertNull($this->membershipStatus($person), $label);
            $this->group->update(['admission' => 'open', 'visibility' => 'public', 'joins_paused_at' => null]);
        }

        // A group the public page does not show is not found, whatever its setting says.
        foreach (['hidden' => ['visibility' => 'hidden'], 'draft' => ['status' => 'draft'], 'archived' => ['status' => 'archived']] as $label => $change) {
            $this->group->update($change);
            $person = $this->person($label);
            $this->actingAs($person)->get('/groups/walkers/join')->assertNotFound();
            $this->actingAs($person)->post('/groups/walkers/join')->assertNotFound();
            $this->assertNull($this->membershipStatus($person), $label);
            $this->group->update(['visibility' => 'public', 'status' => 'active']);
        }
    }

    public function test_a_suspended_account_is_refused(): void
    {
        $person = $this->person();
        $person->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($person)->post('/groups/walkers/join');

        $this->assertNull($this->membershipStatus($person));
    }

    public function test_a_signed_out_visitor_is_sent_to_log_in_and_a_member_is_sent_to_the_group(): void
    {
        $this->get('/groups/walkers/join')->assertRedirect('/login');
        $this->post('/groups/walkers/join')->assertRedirect('/login');

        $this->actingAs($this->owner)->get('/groups/walkers/join')->assertRedirect('/groups/walkers');
    }

    public function test_where_groups_are_off_nobody_but_an_administrator_joins(): void
    {
        config(['groups.enabled' => false]);
        $person = $this->person();

        $this->actingAs($person)->post('/groups/walkers/join')->assertNotFound();
        $this->assertNull($this->membershipStatus($person));
    }

    public function test_joins_are_limited_for_each_person(): void
    {
        $person = $this->person();
        RateLimiter::clear('group-open-join:'.$person->id);
        $this->group->update(['admission' => 'invitation']);

        foreach (range(1, 10) as $_) {
            $this->actingAs($person)->post('/groups/walkers/join')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
        }
        $this->actingAs($person)->post('/groups/walkers/join')->assertSessionHas('error', fn ($error) => str_starts_with($error, 'Too many tries'));
    }

    public function test_an_administrator_sets_how_people_join_and_it_is_written_down(): void
    {
        $this->group->update(['admission' => 'invitation']);
        $values = fn (array $over = []) => ['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public', 'admission' => 'open', ...$over];

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values())->assertSessionHasNoErrors();
        $this->assertSame('open', $this->group->fresh()->admission);
        $this->assertSame(1, ModerationLog::where('action', 'admission_changed')->where('community_group_id', $this->group->id)->where('note', 'open')->where('actor_id', $this->admin->id)->count());

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values())->assertSessionHasNoErrors();
        $this->assertSame(1, ModerationLog::where('action', 'admission_changed')->count());
    }

    public function test_open_is_refused_for_a_group_that_is_not_public_and_moving_away_from_public_resets_it(): void
    {
        $values = fn (array $over = []) => ['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'listed', 'admission' => 'open', ...$over];

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values())->assertSessionHasErrors('admission');
        $this->assertSame('public', $this->group->fresh()->visibility);

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values(['admission' => 'invitation']))->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);

        // The visibility alone is sent: the group goes back to invitation in the same save.
        $this->group->update(['visibility' => 'public', 'admission' => 'open']);
        $only = ['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'hidden'];
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $only)->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);
        $this->assertSame(1, ModerationLog::where('action', 'admission_changed')->where('note', 'invitation')->count());
    }

    public function test_a_new_group_made_by_an_administrator_can_be_open(): void
    {
        $this->actingAs($this->admin)->post('/admin/groups', ['name' => 'Gardeners', 'slug' => '', 'status' => 'active', 'visibility' => 'public', 'admission' => 'open'])->assertSessionHasNoErrors();

        $this->assertSame('open', CommunityGroup::where('slug', 'gardeners')->value('admission'));
    }

    public function test_a_leader_changes_how_people_join_only_with_the_permission(): void
    {
        $leader = $this->person('Co', 'co_organizer');
        $send = fn (string $admission) => $this->actingAs($leader->fresh())->put('/groups/walkers/settings', ['visibility' => 'public', 'admission' => $admission]);

        $this->actingAs($leader)->get('/groups/walkers/settings')->assertInertia(fn (Assert $p) => $p->where('mayChooseAccess', false)->where('group.admission', 'open'));
        $send('invitation')->assertSessionHasErrors('admission');
        $this->assertSame('open', $this->group->fresh()->admission);
        // The value it already has is not a change.
        $send('open')->assertSessionHasNoErrors();

        Permission::findOrCreate(GroupRules::SET_ACCESS, 'web');
        $leader->givePermissionTo(GroupRules::SET_ACCESS);
        $send('invitation')->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);
        $this->assertSame(1, ModerationLog::where('action', 'admission_changed')->where('actor_id', $leader->id)->where('community_group_id', $this->group->id)->count());
    }
}
