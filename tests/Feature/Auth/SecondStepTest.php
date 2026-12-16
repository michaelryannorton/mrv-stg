<?php

namespace Tests\Feature\Auth;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Notifications\SecondStepCode;
use App\Support\Account\SecondStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecondStepTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.second_step.enabled' => true, 'app.invite_only' => true, 'groups.enabled' => true]);
        foreach (['administrator', 'editor', 'curator', 'market_manager', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        Notification::fake();
        $this->admin = User::factory()->create()->assignRole('administrator');
    }

    private function code(User $user): string
    {
        return Notification::sent($user, SecondStepCode::class)->last()->code;
    }

    public function test_an_administrator_is_held_at_the_code_screen_and_comes_back_to_the_page_asked_for(): void
    {
        $this->actingAs($this->admin)->get('/settings/profile')->assertRedirect('/two-step');
        $this->actingAs($this->admin)->patch('/settings/profile', ['name' => 'Changed', 'email' => $this->admin->email])
            ->assertRedirect('/two-step');
        $this->assertNotSame('Changed', $this->admin->fresh()->name);

        $this->get('/two-step')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/two-step')->where('sent', true)->where('email', fn (string $shown) => str_contains($shown, '•')));
        $this->get('/two-step');
        Notification::assertSentToTimes($this->admin, SecondStepCode::class, 1);

        $this->post('/two-step', ['code' => $this->code($this->admin)])->assertRedirect(url('/settings/profile'));
        $this->get('/settings/profile')->assertOk();
    }

    public function test_a_wrong_code_is_refused_and_five_wrong_codes_end_it(): void
    {
        $this->actingAs($this->admin)->get('/two-step');
        $right = $this->code($this->admin);
        $wrong = $right === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $try) {
            $this->post('/two-step', ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post('/two-step', ['code' => $right])->assertSessionHasErrors('code');
        $this->get('/settings/profile')->assertRedirect('/two-step');
    }

    public function test_an_old_code_stops_working(): void
    {
        $this->actingAs($this->admin)->get('/two-step');
        $code = $this->code($this->admin);
        $this->travel(11)->minutes();

        $this->post('/two-step', ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_remembered_device_is_not_asked_again_until_the_password_changes(): void
    {
        $this->actingAs($this->admin)->get('/two-step');
        $cookie = $this->post('/two-step', ['code' => $this->code($this->admin), 'remember' => true])
            ->assertCookie(SecondStep::COOKIE)->getCookie(SecondStep::COOKIE);
        $this->flushSession();

        $this->withCookie(SecondStep::COOKIE, $cookie->getValue())->actingAs($this->admin)->get('/settings/profile')->assertOk();
        $this->flushSession();

        $this->admin->forceFill(['password' => bcrypt('another-password-entirely')])->save();
        $this->withCookie(SecondStep::COOKIE, $cookie->getValue())->actingAs($this->admin->fresh())->get('/settings/profile')
            ->assertRedirect('/two-step');
    }

    public function test_another_persons_remembered_device_does_not_count(): void
    {
        $other = User::factory()->create()->assignRole('administrator');
        $this->actingAs($this->admin)->get('/two-step');
        $cookie = $this->post('/two-step', ['code' => $this->code($this->admin), 'remember' => true])->getCookie(SecondStep::COOKIE);
        $this->flushSession();

        $this->withCookie(SecondStep::COOKIE, $cookie->getValue())->actingAs($other)->get('/settings/profile')->assertRedirect('/two-step');
    }

    public function test_group_leaders_and_moderators_are_asked_and_members_are_not(): void
    {
        $group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        foreach (['owner' => true, 'co_organizer' => true, 'moderator' => true, 'member' => false] as $role => $asked) {
            $person = User::factory()->create()->assignRole('resident');
            $group->appoint($person, $role);

            $this->assertSame($asked, SecondStep::requiredFor($person), $role);
        }
        $leader = User::factory()->create()->assignRole('resident');
        $group->appoint($leader, 'moderator');
        $this->actingAs($leader)->get('/groups')->assertRedirect('/two-step');
        // A community-only account can reach the step itself while the site is private.
        $this->get('/two-step')->assertOk();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_editors_and_curators_are_asked_and_other_staff_roles_are_not(): void
    {
        foreach (['editor' => true, 'curator' => true, 'market_manager' => false, 'resident' => false] as $role => $asked) {
            $person = User::factory()->create()->assignRole($role);

            $this->assertSame($asked, SecondStep::requiredFor($person), $role);
        }
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['auth.second_step.enabled' => false]);

        $this->actingAs($this->admin)->get('/settings/profile')->assertOk();
        Notification::assertNothingSent();
    }
}
