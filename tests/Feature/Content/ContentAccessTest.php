<?php

namespace Tests\Feature\Content;

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Every /content route is for administrators and editors. The tests walk the live route list, so a new content.* route
 * added without the role middleware fails here.
 */
class ContentAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<LaravelRoute> */
    private function contentRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route) => str_starts_with($route->getName() ?? '', 'content.'))
            ->values()
            ->all();
    }

    private function request(LaravelRoute $route)
    {
        $parameters = collect($route->parameterNames())->mapWithKeys(fn ($name) => [$name => $name === 'key' ? 'geocaching' : 1])->all();

        return $this->call($route->methods()[0], route($route->getName(), $parameters));
    }

    private function userWith(?string $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            Role::findOrCreate($role);
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_there_are_content_routes_to_protect(): void
    {
        $this->assertGreaterThanOrEqual(14, count($this->contentRoutes()));
        foreach ($this->contentRoutes() as $route) {
            $this->assertStringStartsWith('content/', $route->uri());
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        foreach ($this->contentRoutes() as $route) {
            $response = $this->request($route);

            $this->assertTrue(
                $response->isRedirect() && str_contains($response->headers->get('Location'), '/login'),
                "Guest was not redirected to login on {$route->getName()} (status {$response->status()}).",
            );
        }
    }

    public function test_other_roles_are_refused(): void
    {
        // The pictures routes look the record up before the role, so give them one to find.
        Media::create(['key' => 'a', 'original_name' => 'a.jpg', 'width' => 1, 'height' => 1, 'widths' => [1], 'bytes' => 1]);
        foreach ([null, 'curator', 'organization_manager', 'artist'] as $role) {
            $this->actingAs($this->userWith($role));
            foreach ($this->contentRoutes() as $route) {
                $this->assertSame(403, $this->request($route)->status(), "{$route->getName()} did not refuse ".($role ?? 'a user with no role').'.');
            }
        }
    }

    public function test_editors_and_administrators_reach_the_screens(): void
    {
        foreach (['editor', 'administrator'] as $role) {
            $this->actingAs($this->userWith($role));
            $this->get(route('content.pages.index'))->assertOk();
            $this->get(route('content.pages.edit', 'geocaching'))->assertOk();
            $this->get(route('content.media.index'))->assertOk();
        }
    }

    public function test_an_editor_still_does_not_reach_admin(): void
    {
        $this->actingAs($this->userWith('editor'));

        $this->get(route('admin.channels.index'))->assertForbidden();
    }
}
