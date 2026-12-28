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
        $this->assertSame(['Your account', 'For artists', ...self::PUBLIC_PARTS], $this->titles($this->userWith('artist')));
        $this->assertSame(['Your account', 'For curators', ...self::PUBLIC_PARTS], $this->titles($this->userWith('curator')));
        $this->assertSame(['Your account', 'For market managers', ...self::PUBLIC_PARTS], $this->titles($this->userWith('market_manager')));
        $this->assertSame(['Your account', 'For organization managers', ...self::PUBLIC_PARTS], $this->titles($this->userWith('organization_manager')));
        $this->assertSame(['Your account', 'For curators', 'Working on collections', 'For editors', ...self::PUBLIC_PARTS], $this->titles($this->userWith('editor')));
        $this->assertSame(['Your account', 'Working on collections', ...self::PUBLIC_PARTS], $this->titles($this->userWith('collection_editor')));
        $this->assertSame(
            ['Your account', 'For artists', 'For market managers', 'For organization managers', 'For curators', 'Working on collections', 'For editors', 'For administrators', 'Groups', 'Leading a group', ...self::PUBLIC_PARTS],
            $this->titles($this->userWith('administrator')),
        );
    }

    public function test_every_section_address_is_used_once_and_every_link_within_the_manual_lands(): void
    {
        $viewers = [null, ...array_map(fn (string $role) => $this->userWith($role), ['artist', 'curator', 'collection_editor', 'editor', 'administrator'])];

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

    public function test_each_data_page_links_to_its_section(): void
    {
        $sections = array_column(array_merge(...array_column((new Manual)->partsFor(null), 'sections')), 'id');
        $pages = [
            'overview' => 'page-overview', 'city' => 'page-city', 'garden' => 'page-garden', 'airquality' => 'page-air',
            'climate' => 'page-climate', 'earthquakes' => 'page-earthquakes', 'groundwater' => 'page-groundwater', 'data' => 'page-data',
        ];

        foreach ($pages as $folder => $section) {
            $this->assertContains($section, $sections, $folder);
            $this->assertStringContainsString('/manual#'.$section.'"', (string) file_get_contents(resource_path("js/pages/{$folder}/index.tsx")), $folder);
        }
    }

    /** Each chart's "How to read this chart" link goes to a section that exists, and each chart section is linked from its page. */
    public function test_each_chart_links_to_its_manual_section(): void
    {
        $sections = array_column(array_merge(...array_column((new Manual)->partsFor(null), 'sections')), 'id');
        $linked = [];

        foreach (glob(resource_path('js/pages/*/index.tsx')) as $file) {
            preg_match_all('/<ChartHelp id="([^"]+)"/', (string) file_get_contents($file), $found);
            foreach ($found[1] as $id) {
                $this->assertContains($id, $sections, "{$id} in {$file}");
                $linked[] = $id;
            }
        }

        $this->assertCount(count($linked), array_unique($linked), 'a section is linked from two charts');
        $this->assertGreaterThanOrEqual(15, count($linked)); // the redesigned weather pages have notes instead
    }

    /** The notes beside the titles of the weather pages link to the part of the manual about each source. */
    public function test_each_data_note_links_to_a_source_that_the_manual_describes(): void
    {
        $sections = array_column(array_merge(...array_column((new Manual)->partsFor(null), 'sections')), 'id');
        $code = (string) file_get_contents(resource_path('js/components/mrv/data-note.tsx'));
        $this->assertSame(1, preg_match('/export const SOURCES = \{(.*?)\} as const/s', $code, $list));
        preg_match_all("/\\['([a-z-]+)',/", $list[1], $found);

        $this->assertCount(8, $found[1]);
        foreach ($found[1] as $source) {
            $this->assertContains('source-'.$source, $sections);
        }
        $this->assertStringContainsString('/manual#source-', $code);
    }

    /** A new page for visitors is described in the manual before it is finished. */
    public function test_every_public_page_is_linked_from_the_manual(): void
    {
        $html = implode('', array_column(array_merge(...array_column((new Manual)->partsFor(null), 'sections')), 'html'));
        $pages = [
            'overview', 'weather-by-town', 'compare-cities', 'garden-and-grow', 'air-quality', 'climate-projections', 'earthquakes', 'groundwater',
            'data-explorer', 'events', 'channels', 'submit-event', 'public-art', 'local-artists', 'route-66', 'farmers-markets',
            'activities', 'activities/geocaching',
        ];

        foreach ($pages as $page) {
            $this->assertStringContainsString('href="/'.$page.'"', $html, $page);
        }
    }
}
