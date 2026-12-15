<?php

namespace Tests\Feature\Invitations;

use App\Models\Artist;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Roles-work phase 1: a person may hold several roles, and none ticked means a community member. */
class SeveralRolesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['name' => 'Owner'])->assignRole('administrator');
    }

    private function artist(): Artist
    {
        return Artist::create(['code' => 'T'.fake()->unique()->numberBetween(1, 99999), 'name' => fake()->name()]);
    }

    private function invite(array $fields): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', ...$fields])
            ->assertSessionHasNoErrors();
    }

    public function test_an_invitation_can_carry_several_roles(): void
    {
        Notification::fake();
        $artist = $this->artist();

        $this->invite(['roles' => ['artist', 'editor'], 'artist_id' => $artist->id]);

        $user = User::where('email', 'pat@example.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['editor', 'artist'], $user->getRoleNames()->all());
        $this->assertSame($user->id, $artist->fresh()->user_id);
        Notification::assertSentToTimes($user, UserInvitation::class, 1);
    }

    public function test_an_invitation_with_no_role_ticked_makes_a_community_member(): void
    {
        Notification::fake();

        $this->invite(['roles' => []]);

        $this->assertSame(['resident'], User::where('email', 'pat@example.test')->firstOrFail()->getRoleNames()->all());
    }

    public function test_the_email_names_every_role_and_what_each_allows(): void
    {
        $user = User::factory()->create(['name' => 'Pat']);

        $text = implode(' ', (new UserInvitation('tok', 'Owner', ['editor', 'curator', 'artist']))->toMail($user)->introLines);

        $this->assertStringContainsString('Owner has invited you to Mojave River Valley as an editor, a curator and an artist.', $text);
        $this->assertStringContainsString('As an editor you can edit pages', $text);
        $this->assertStringContainsString('As a curator you help curate events', $text);
        $this->assertStringContainsString('As an artist you look after your artist page.', $text);
    }

    public function test_a_resent_invitation_keeps_all_the_roles(): void
    {
        Notification::fake();
        $this->invite(['roles' => ['editor', 'curator']]);
        $user = User::where('email', 'pat@example.test')->firstOrFail();
        $user->forceFill(['invited_at' => now()->subMinutes(5)])->save();

        $this->actingAs($this->admin())->post(route('admin.users.resend', $user))->assertSessionHas('success');

        Notification::assertSentTo($user, UserInvitation::class, fn (UserInvitation $mail) => $mail->roles === ['editor', 'curator']);
    }

    public function test_removing_one_role_leaves_the_others(): void
    {
        $user = User::factory()->create()->assignRole(['editor', 'curator']);
        $this->actingAs($this->admin());

        $this->put(route('admin.users.update', $user), ['roles' => ['editor']])->assertRedirect(route('admin.users.index'));

        $this->assertSame(['editor'], $user->fresh()->getRoleNames()->all());
    }

    public function test_unticking_the_last_role_makes_a_community_member_and_ticking_one_removes_that(): void
    {
        $user = User::factory()->create()->assignRole('curator');
        $this->actingAs($this->admin());

        $this->put(route('admin.users.update', $user), ['roles' => []])->assertSessionHasNoErrors();
        $this->assertSame(['resident'], $user->fresh()->getRoleNames()->all());

        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'editor']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['curator', 'editor'], $user->fresh()->getRoleNames()->all());
    }

    public function test_a_person_with_several_roles_keeps_what_each_role_grants(): void
    {
        $user = User::factory()->create()->assignRole(['editor', 'artist']);

        $this->assertTrue($user->can('art.manage'));
        $this->assertTrue($user->can('artist-page.edit'));
        $this->assertTrue($user->can('channels.curate'));
    }

    public function test_artist_with_another_role_is_tied_to_the_picked_page_and_untied_when_unticked(): void
    {
        $artist = $this->artist();
        $user = User::factory()->create()->assignRole('curator');
        $this->actingAs($this->admin());

        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'artist']])->assertSessionHasErrors('artist_id');
        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'artist'], 'artist_id' => $artist->id])->assertSessionHasNoErrors();
        $this->assertSame($user->id, $artist->fresh()->user_id);

        $this->put(route('admin.users.update', $user), ['roles' => ['curator']])->assertSessionHasNoErrors();
        $this->assertNull($artist->fresh()->user_id);
        $this->assertSame(['curator'], $user->fresh()->getRoleNames()->all());
    }

    public function test_administrator_or_unknown_roles_cannot_be_mixed_in_and_an_administrator_account_is_not_managed(): void
    {
        $user = User::factory()->create()->assignRole('curator');
        $other = User::factory()->create()->assignRole('administrator');
        $this->actingAs($this->admin());

        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'administrator']])->assertSessionHasErrors('roles.1');
        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'resident']])->assertSessionHasErrors('roles.1');
        $this->put(route('admin.users.update', $user), ['roles' => ['curator', 'curator']])->assertSessionHasErrors('roles.0');
        $this->assertSame(['curator'], $user->fresh()->getRoleNames()->all());

        $this->put(route('admin.users.update', $other), ['roles' => ['editor']])->assertNotFound();
        $this->assertSame(['administrator'], $other->fresh()->getRoleNames()->all());
    }

    public function test_the_users_page_lists_every_role_of_a_person(): void
    {
        User::factory()->create(['name' => 'Pat'])->assignRole(['editor', 'artist']);
        $this->actingAs($this->admin());

        $this->get(route('admin.users.index'))->assertInertia(fn ($page) => $page
            ->where('users.1.name', 'Pat')
            ->where('users.1.roles', fn ($roles) => collect($roles)->sort()->values()->all() === ['artist', 'editor']));
    }

    public function test_the_edit_page_offers_the_invitable_roles_and_lists_the_held_ones(): void
    {
        $user = User::factory()->create()->assignRole(['editor', 'curator']);
        $this->actingAs($this->admin());

        $this->get(route('admin.users.edit', $user))->assertInertia(fn ($page) => $page
            ->where('roles', ['editor', 'curator', 'artist', 'market_manager', 'organization_manager'])
            ->where('user.roles', fn ($roles) => collect($roles)->sort()->values()->all() === ['curator', 'editor']));
    }

    public function test_sign_in_lands_on_the_curator_workspace_only_for_editors_and_curators(): void
    {
        foreach ([['curator'], ['editor'], ['editor', 'curator']] as $roles) {
            $user = User::factory()->create()->assignRole($roles);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('curate.index', absolute: false));
            auth()->logout();
        }

        foreach ([['editor', 'artist'], ['curator', 'artist'], ['artist'], ['administrator']] as $roles) {
            $user = User::factory()->create()->assignRole($roles);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
            auth()->logout();
        }
    }
}
