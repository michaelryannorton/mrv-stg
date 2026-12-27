<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\SecondStepCode;
use App\Notifications\SignInLinkMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SignInLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.second_step.enabled' => true, 'app.invite_only' => true, 'groups.enabled' => true]);
        foreach (['administrator', 'editor', 'curator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        Notification::fake();
        $this->admin = User::factory()->create(['email' => 'ann@example.test'])->assignRole('administrator');
    }

    private function link(User $user, array $with = []): string
    {
        $this->post('/login/link', ['email' => $user->email, ...$with])->assertRedirect('/login')->assertSessionHas('status');

        return Notification::sent($user, SignInLinkMail::class)->last()->url;
    }

    public function test_a_link_signs_a_person_in_once_and_asks_for_no_code(): void
    {
        $url = $this->link($this->admin);

        // Opening it, as a mail program may do, changes nothing and does not use it up.
        foreach ([1, 2] as $time) {
            $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag')
                ->assertInertia(fn (Assert $page) => $page->component('auth/sign-in-link')->where('email', 'an•@example.test'));
            $this->assertGuest();
        }

        $this->post($url)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->admin);
        $this->get('/settings/profile')->assertOk();
        Notification::assertNotSentTo($this->admin, SecondStepCode::class);

        $this->post('/logout');
        $this->get($url)->assertRedirect('/login')->assertSessionHas('status', __('account.sign_in_link_stale'));
        $this->post($url)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_answer_does_not_say_who_has_an_account(): void
    {
        $known = $this->post('/login/link', ['email' => $this->admin->email]);
        $unknown = $this->post('/login/link', ['email' => 'nobody@example.test']);

        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
        $known->assertSessionHas('status', __('account.sign_in_link_sent', ['minutes' => 15]));
        $unknown->assertSessionHas('status', __('account.sign_in_link_sent', ['minutes' => 15]));
        Notification::assertCount(1);
    }

    public function test_a_suspended_or_invited_account_gets_no_link_and_a_suspended_one_cannot_use_one(): void
    {
        $suspended = User::factory()->create(['suspended_at' => now()]);
        $invited = User::factory()->create(['invited_at' => now(), 'invitation_accepted_at' => null]);
        $this->post('/login/link', ['email' => $suspended->email]);
        $this->post('/login/link', ['email' => $invited->email]);
        Notification::assertNothingSent();

        $url = $this->link($this->admin);
        $this->admin->forceFill(['suspended_at' => now()])->save();
        $this->post($url)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_link_ends_with_time_and_with_a_new_password_or_address(): void
    {
        $url = $this->link($this->admin);
        $this->travel(16)->minutes();
        $this->post($url)->assertRedirect('/login');
        $this->assertGuest();

        $url = $this->link($this->admin);
        $this->admin->forceFill(['password' => bcrypt('another-password-entirely')])->save();
        $this->post($url)->assertRedirect('/login');
        $this->assertGuest();

        $url = $this->link($this->admin);
        $this->admin->forceFill(['email' => 'new@example.test'])->save();
        $this->post($url)->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login/link/not-a-token')->assertRedirect('/login');
    }

    public function test_one_address_cannot_be_sent_many(): void
    {
        foreach ([1, 2, 3] as $time) {
            $this->post('/login/link', ['email' => 'ann@example.test'])->assertSessionHasNoErrors();
        }
        $this->post('/login/link', ['email' => ' ANN@example.test '])->assertSessionHasErrors('email');
        Notification::assertSentToTimes($this->admin, SignInLinkMail::class, 3);
        // The same for an address with no account.
        foreach ([1, 2, 3] as $time) {
            $this->post('/login/link', ['email' => 'nobody@example.test'])->assertSessionHasNoErrors();
        }
        $this->post('/login/link', ['email' => 'nobody@example.test'])->assertSessionHasErrors('email');
    }

    public function test_it_goes_on_to_the_page_asked_for_and_can_keep_the_person_signed_in(): void
    {
        $member = User::factory()->create()->assignRole('resident');
        $this->withSession(['url.intended' => url('/groups/walkers')]);
        $url = $this->link($member, ['remember' => true]);
        $this->flushSession();

        $response = $this->post($url)->assertRedirect(url('/groups/walkers'));
        $this->assertNotNull(collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web')));
    }

    public function test_the_token_is_not_kept_in_the_cache(): void
    {
        config(['cache.default' => 'database']);
        $token = basename($this->link($this->admin));

        $rows = DB::table('cache')->get();
        $this->assertNotEmpty($rows);
        $this->assertStringNotContainsString($token, json_encode($rows));
    }

    public function test_the_link_with_a_code_finishes_the_step_only_in_the_browser_that_asked(): void
    {
        $this->actingAs($this->admin)->get('/settings/profile')->assertRedirect('/two-step');
        $this->get('/two-step')->assertOk();
        $url = Notification::sent($this->admin, SecondStepCode::class)->last()->url;
        $asked = session()->all();

        // Another browser, signed out: nothing happens there, and nothing happens in the first one.
        auth()->logout();
        $this->flushSession();
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/two-step-link')->where('waiting', false));
        $this->assertGuest();

        // Another session of the same person, which asked for no code.
        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('waiting', true));
        $this->get('/settings/profile')->assertRedirect('/two-step');

        $this->flushSession();
        $this->withSession($asked)->actingAs($this->admin)->get('/two-step/link/wrong')->assertInertia(fn (Assert $page) => $page->component('auth/two-step-link'));
        $this->get($url)->assertRedirect(url('/settings/profile'));
        $this->get('/settings/profile')->assertOk();
        // The first tab still shows the box for the code.
        $this->post('/two-step', ['code' => '000000'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_the_link_with_a_code_ends_when_the_code_does(): void
    {
        $this->actingAs($this->admin)->get('/two-step');
        $url = Notification::sent($this->admin, SecondStepCode::class)->last()->url;
        $this->travel(11)->minutes();

        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('auth/two-step-link'));
        $this->get('/settings/profile')->assertRedirect('/two-step');
    }
}
