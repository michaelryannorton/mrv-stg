<?php

namespace Tests\Feature\Groups;

use App\Http\Middleware\EnsureHolidayLightsOn;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An account that came in through a group reaches the Groups section and its own account, and nothing else. */
class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
    }

    private function resident(): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    /** Route names this test expects to be open. Kept apart from MemberAccess, so widening it there fails here. The details.* links are signed and open to anyone who holds one. The admin.safety.* routes are open to the route and closed by their own middleware to anyone without the permission (SafetyScreensTest). profile.staff-email is open because a limited account can be given the review of held posts; it refuses anyone who gets no staff notice (StaffNoticeTest). */
    private function expectedOpen(?string $name, string $uri): bool
    {
        return in_array($uri, ['login', 'confirm-password', 'settings', 'up'], true)
            || ($name !== null && preg_match('/^(groups\.|admin\.safety\.|details\.|two-step\.|password\.|invitation\.|verification\.|login$|logout$|profile\.(edit|update|about|event-email|event-email-timing|staff-email|email\.(confirm|confirm\.store|cancel)|deletion\.(store|destroy)|data(\.confirm)?)$|appearance$)/', $name) === 1);
    }

    public function test_every_other_route_refuses_a_resident(): void
    {
        $this->actingAs($this->resident());
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            // The fallback route serves pages made in the editor; it is tested on its own below.
            if (! in_array('web', $route->gatherMiddleware(), true) || $route->isFallback || $this->expectedOpen($route->getName(), $route->uri())) {
                continue;
            }

            $uri = preg_replace_callback('/\{([^}?]+)\??\}/', fn (array $m) => match ($m[1]) {
                'uuid' => (string) Str::uuid(),
                'action' => 'feature',
                'collection' => 'outdoors',
                default => '1',
            }, $route->uri());
            $method = $route->methods()[0];
            $response = $this->call($method, '/'.ltrim($uri, '/'));
            $label = "{$method} {$route->uri()} answered {$response->getStatusCode()}";

            if (in_array(EnsureHolidayLightsOn::class, $route->gatherMiddleware(), true)) {
                $this->assertSame(404, $response->getStatusCode(), $label); // A hidden section answers as an unknown address does.
            } elseif ($method === 'GET') {
                $this->assertSame(route('groups.index'), $response->headers->get('Location'), $label);
            } else {
                $this->assertSame(403, $response->getStatusCode(), $label);
            }
            $checked++;
        }

        $this->assertGreaterThan(100, $checked);
    }

    public function test_a_resident_reaches_groups_and_their_own_settings(): void
    {
        $this->actingAs($this->resident());

        $this->get('/groups')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/settings/profile')->assertOk();
        $this->get('/settings/password')->assertOk();
        $this->get('/settings')->assertRedirect('/settings/profile');
    }

    public function test_an_account_with_no_role_is_limited_too(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect(route('groups.index'));
    }

    public function test_an_address_with_no_route_shows_a_resident_nothing(): void
    {
        $this->actingAs($this->resident())->get('/no-such-page')->assertNotFound();
    }

    /** @return array<string, array{0: string}> */
    public static function staffRoles(): array
    {
        return ['administrator' => ['administrator'], 'editor' => ['editor'], 'curator' => ['curator'], 'organization manager' => ['organization_manager'], 'artist' => ['artist']];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_are_not_limited(string $role): void
    {
        $this->actingAs(User::factory()->create()->assignRole($role))->get('/events')->assertOk();
    }

    public function test_a_staff_member_who_is_also_a_resident_is_not_limited(): void
    {
        $user = $this->resident()->assignRole('curator');

        $this->actingAs($user)->get('/events')->assertOk();
    }

    public function test_the_limit_ends_when_the_site_opens(): void
    {
        config(['app.invite_only' => false]);

        $this->actingAs($this->resident())->get('/events')->assertOk();
    }

    public function test_a_resident_lands_on_groups_after_signing_in(): void
    {
        $user = $this->resident();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('groups.index', absolute: false));
    }

    public function test_while_groups_is_switched_off_only_an_administrator_sees_it(): void
    {
        config(['groups.enabled' => false]);

        $this->actingAs($this->resident())->get('/groups')->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/groups')->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('administrator'))->get('/groups')->assertOk();
    }

    public function test_a_signed_out_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/groups')->assertRedirect(route('login'));
    }
}
