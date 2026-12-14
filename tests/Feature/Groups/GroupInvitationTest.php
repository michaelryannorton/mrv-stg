<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupSignup;
use App\Models\User;
use App\Notifications\GroupAccountExists;
use App\Notifications\GroupInvitationMail;
use App\Notifications\GroupSignupConfirmation;
use App\Support\Groups\Invitations;
use App\Support\Groups\InviteCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupInvitationTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->leader = $this->person();
        $this->group->appoint($this->leader, 'owner');
    }

    private function person(array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    private function code(int $uses = 1): string
    {
        return app(Invitations::class)->code($this->group, $this->leader, $uses, 7, 'member');
    }

    private function details(array $overrides = []): array
    {
        return [
            'name' => 'New Person', 'email' => 'new@example.org', 'password' => 'a-long-test-password',
            'password_confirmation' => 'a-long-test-password', 'adult' => true, 'terms' => true, ...$overrides,
        ];
    }

    /** The token in the confirmation email that was sent. */
    private function sentToken(): string
    {
        $token = '';
        Notification::assertSentOnDemand(GroupSignupConfirmation::class, function (GroupSignupConfirmation $mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        return $token;
    }

    public function test_a_code_is_stored_only_as_a_hash(): void
    {
        $code = $this->code();

        $this->assertSame(8, strlen($code));
        $this->assertDatabaseMissing('group_invitations', ['code_hash' => $code]);
        $this->assertDatabaseHas('group_invitations', ['code_hash' => InviteCode::hash($code)]);
    }

    public function test_a_signed_out_person_can_type_a_code_in_any_case(): void
    {
        $code = $this->code();

        $this->get('/join')->assertOk();
        $this->post('/join', ['code' => strtolower(InviteCode::display($code))])->assertRedirect("/join/{$code}");
        $this->get("/join/{$code}")->assertInertia(fn (Assert $page) => $page->component('groups/join/show')->where('state', 'signup')->where('group.name', 'Walkers'));
        $this->get('/join/policy/terms')->assertOk();
        $this->get('/join/policy/privacy')->assertOk();
    }

    public function test_no_account_exists_until_the_address_is_confirmed(): void
    {
        $code = $this->code();

        $this->post("/join/{$code}", $this->details())->assertInertia(fn (Assert $page) => $page->component('groups/join/check-email'));
        $this->assertNull(User::where('email', 'new@example.org')->first());
        $token = $this->sentToken();

        // Opening the link changes nothing; the button does.
        $this->get("/join/confirm/{$token}")->assertOk();
        $this->assertNull(User::where('email', 'new@example.org')->first());
        $this->post("/join/confirm/{$token}");

        $user = User::where('email', 'new@example.org')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole('resident'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('member', $this->group->membershipFor($user)->role);
        $this->assertTrue(Invitations::hasAcceptedTerms($user));
        $this->assertSame(1, $this->group->invitations()->first()->uses);
        $this->assertSame(0, GroupSignup::count());
    }

    public function test_age_and_terms_are_required(): void
    {
        $code = $this->code();

        $this->post("/join/{$code}", $this->details(['adult' => false, 'terms' => false]))->assertSessionHasErrors(['adult', 'terms']);
        $this->assertSame(0, GroupSignup::count());
    }

    public function test_an_address_with_an_account_gets_the_same_answer_and_a_different_email(): void
    {
        $code = $this->code();
        $existing = $this->person(['email' => 'here@example.org']);

        $this->post("/join/{$code}", $this->details(['email' => 'here@example.org']))
            ->assertInertia(fn (Assert $page) => $page->component('groups/join/check-email'));

        Notification::assertSentOnDemand(GroupAccountExists::class);
        $this->assertSame(0, GroupSignup::count());
        $this->assertNull($this->group->membershipFor($existing));
    }

    public function test_a_signed_in_person_joins_without_a_new_account(): void
    {
        $code = $this->code();
        $person = $this->person();

        $this->actingAs($person)->post("/join/{$code}", ['adult' => true, 'terms' => true])->assertRedirect('/groups/walkers');

        $this->assertSame('member', $this->group->membershipFor($person)->role);
    }

    public function test_an_emailed_invitation_makes_the_account_at_once_and_only_for_that_address(): void
    {
        $this->actingAs($this->leader)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'Friend@Example.org', 'role' => 'member']);
        $code = '';
        Notification::assertSentOnDemand(GroupInvitationMail::class, function (GroupInvitationMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->assertSame(InviteCode::LINKED, strlen($code));

        $this->actingAs($this->person())->get("/join/{$code}")->assertInertia(fn (Assert $page) => $page->where('state', 'wrong-account'));
        auth()->logout();
        $this->post("/join/{$code}", $this->details(['email' => 'someone.else@example.org']));

        $this->assertNull(User::where('email', 'someone.else@example.org')->first());
        $this->assertSame('member', $this->group->membershipFor(User::where('email', 'friend@example.org')->firstOrFail())->role);
    }

    public function test_a_code_stops_at_its_use_limit_when_it_expires_and_when_withdrawn(): void
    {
        $used = $this->code();
        $this->actingAs($this->person())->post("/join/{$used}", ['adult' => true, 'terms' => true]);
        auth()->logout();
        $this->get("/join/{$used}")->assertInertia(fn (Assert $page) => $page->component('groups/join/invalid'));

        $expired = $this->code();
        $this->travel(8)->days();
        $this->get("/join/{$expired}")->assertInertia(fn (Assert $page) => $page->component('groups/join/invalid'));
        $this->travelBack();

        $withdrawn = $this->code();
        $id = $this->group->invitations()->latest('id')->value('id');
        $this->actingAs($this->leader)->delete("/groups/walkers/invitations/{$id}")->assertRedirect();
        auth()->logout();
        $this->get("/join/{$withdrawn}")->assertInertia(fn (Assert $page) => $page->component('groups/join/invalid'));
    }

    public function test_two_people_cannot_both_use_a_code_for_one(): void
    {
        $code = $this->code();
        $this->post("/join/{$code}", $this->details(['email' => 'first@example.org']));
        $token = $this->sentToken();
        $this->actingAs($this->person())->post("/join/{$code}", ['adult' => true, 'terms' => true]);
        auth()->logout();

        $this->post("/join/confirm/{$token}");

        $this->assertNull(User::where('email', 'first@example.org')->first());
        $this->assertGuest();
    }

    public function test_a_banned_person_cannot_return_with_a_code(): void
    {
        $person = $this->person();
        $this->group->end($this->group->appoint($person, 'member'), 'banned');
        $code = $this->code();

        $this->actingAs($person)->post("/join/{$code}", ['adult' => true, 'terms' => true])->assertSessionHas('error');

        $this->assertNull($this->group->membershipFor($person));
    }

    public function test_who_may_invite_and_with_which_role(): void
    {
        $member = $this->person();
        $this->group->appoint($member, 'member');

        $this->actingAs($member)->get('/groups/walkers/invitations')->assertForbidden();
        $this->actingAs($this->person())->get('/groups/walkers/invitations')->assertNotFound();
        $this->actingAs($this->leader)->post('/groups/walkers/invitations', ['kind' => 'code', 'uses' => 1, 'days' => 7, 'role' => 'owner'])
            ->assertSessionHasErrors('role');
        $this->actingAs($this->leader)->post('/groups/walkers/invitations', ['kind' => 'code', 'uses' => 3, 'days' => 7, 'role' => 'member'])
            ->assertSessionHas('new_code');
    }

    public function test_a_leader_who_is_removed_leaves_no_working_invitations(): void
    {
        $code = $this->code();

        $this->group->end($this->group->membershipFor($this->leader), 'removed');

        $this->assertNull(app(Invitations::class)->usable($code));
    }

    public function test_nobody_joins_with_the_switch_off(): void
    {
        $code = $this->code();
        config(['groups.enabled' => false]);

        $this->get('/join')->assertNotFound();
        $this->get("/join/{$code}")->assertNotFound();
        $this->post("/join/{$code}", $this->details())->assertNotFound();
    }
}
