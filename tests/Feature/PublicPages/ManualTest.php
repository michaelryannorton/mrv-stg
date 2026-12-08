<?php

namespace Tests\Feature\PublicPages;

use App\Models\User;
use App\Support\Manual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManualTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_PARTS = ['Start here', 'Weather and climate pages', 'Land, water and stations', 'Community pages', 'Data sources', 'How the site connects to other services'];

    private function userWith(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return list<string> */
    private function titles(?User $user): array
    {
        return array_column((new Manual)->partsFor($user), 'title');
    }

    public function test_the_page_renders_for_a_visitor_with_the_public_parts_only(): void
    {
        config(['app.invite_only' => false]);

        $this->get('/manual')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('manual/index')
            ->has('parts', count(self::PUBLIC_PARTS))
            ->where('parts.0.title', 'Start here'));
    }

    public function test_the_gate_closes_it_like_any_other_page(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/manual')->assertRedirect('/login');
    }

    public function test_each_role_receives_its_own_help(): void
    {
        $this->assertSame(self::PUBLIC_PARTS, $this->titles(null));
        $this->assertSame([...self::PUBLIC_PARTS, 'For artists'], $this->titles($this->userWith('artist')));
        $this->assertSame([...self::PUBLIC_PARTS, 'For curators'], $this->titles($this->userWith('curator')));
        $this->assertSame([...self::PUBLIC_PARTS, 'For curators', 'For editors'], $this->titles($this->userWith('editor')));
        $this->assertSame(
            [...self::PUBLIC_PARTS, 'For artists', 'For curators', 'For editors', 'For administrators'],
            $this->titles($this->userWith('administrator')),
        );
    }

    public function test_every_section_address_is_used_once_and_every_link_within_the_manual_lands(): void
    {
        $viewers = [null, ...array_map(fn (string $role) => $this->userWith($role), ['artist', 'curator', 'editor', 'administrator'])];

        foreach ($viewers as $viewer) {
            $sections = array_merge(...array_column((new Manual)->partsFor($viewer), 'sections'));
            $ids = array_column($sections, 'id');
            $this->assertSame($ids, array_values(array_unique($ids)));

            preg_match_all('/href="#([^"]+)"/', implode('', array_column($sections, 'html')), $found);
            $this->assertSame([], array_values(array_diff($found[1], $ids)), 'A link to a section this reader is not sent.');
        }
    }

    public function test_no_heading_is_left_without_an_address(): void
    {
        foreach ((new Manual)->parts() as $part) {
            foreach ($part['sections'] as $section) {
                $this->assertStringNotContainsString('<h2', $section['html'], $section['id']);
                $this->assertStringNotContainsString('<h3', $section['html'], $section['id']);
                $this->assertStringNotContainsString('{#', $section['html'], $section['id']);
            }
        }
    }

    public function test_every_link_to_a_page_of_the_site_matches_a_route(): void
    {
        $html = implode('', array_column(array_merge(...array_column((new Manual)->parts(), 'sections')), 'html'));
        preg_match_all('/href="(\/[^"#?]*)/', $html, $found);

        foreach (array_unique($found[1]) as $path) {
            $route = Route::getRoutes()->match(request()->create($path));
            $this->assertNotNull($route->getName(), $path);
        }
    }

    /** A new page for visitors is described in the manual before it is finished. */
    public function test_every_public_page_is_linked_from_the_manual(): void
    {
        $html = implode('', array_column(array_merge(...array_column((new Manual)->partsFor(null), 'sections')), 'html'));
        $pages = [
            'overview', 'city-explorer', 'garden-and-grow', 'air-quality', 'climate-projections', 'earthquakes', 'groundwater',
            'data-explorer', 'events', 'channels', 'submit-event', 'public-art', 'local-artists', 'route-66', 'farmers-markets',
            'holiday-lights', 'activities', 'activities/geocaching',
        ];

        foreach ($pages as $page) {
            $this->assertStringContainsString('href="/'.$page.'"', $html, $page);
        }
    }
}
