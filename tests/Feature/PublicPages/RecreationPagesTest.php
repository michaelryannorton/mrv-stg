<?php

namespace Tests\Feature\PublicPages;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The Recreation pages: Activities and Geocaching. Their words and pictures are in resources/js/content/recreation.ts. */
class RecreationPagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: string}> path, route name, Inertia component */
    public static function pages(): array
    {
        return [
            'Activities' => ['/activities', 'activities.index', 'activities/index'],
            'Geocaching' => ['/activities/geocaching', 'activities.geocaching', 'activities/geocaching'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_visitor_sees_the_page_when_the_gate_is_off(string $path, string $name, string $component): void
    {
        config(['app.invite_only' => false]);

        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        $this->assertSame(url($path), route($name));
    }

    #[DataProvider('pages')]
    public function test_the_invite_only_gate_covers_it(string $path, string $name, string $component): void
    {
        config(['app.invite_only' => true]);

        $this->get($path)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create()->assignRole('organization_manager'));
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public function test_every_route_the_activities_name_exists_and_reaches_a_signed_out_visitor(): void
    {
        $content = file_get_contents(resource_path('js/content/recreation.ts'));
        preg_match_all("/route: '([A-Za-z0-9._-]+)'/", $content, $m);
        $reachable = array_merge(config('ziggy.groups.sign_in'), config('ziggy.groups.public'));

        $this->assertContains('activities.geocaching', $m[1]);
        foreach ($m[1] as $name) {
            $this->assertTrue(Route::has($name), "An activity names route '{$name}', which does not exist.");
            $this->assertContains($name, $reachable);
        }
    }

    public function test_every_picture_the_content_names_is_in_the_public_folder(): void
    {
        preg_match_all("#src: '(/[^']+)'#", file_get_contents(resource_path('js/content/recreation.ts')), $m);

        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $src) {
            $this->assertFileExists(public_path(ltrim($src, '/')));
        }
    }
}
