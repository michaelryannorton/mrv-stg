<?php

namespace Tests\Feature\Outdoors;

use App\Models\Outing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** Outdoor recreation: what the import adds, and what the public pages send and leave out. */
class OutdoorsTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    /** @param  array<string, mixed>  $extra */
    private function outing(string $name, array $extra = []): Outing
    {
        $record = Outing::create([
            'source_id' => 'T'.str_pad((string) (Outing::count() + 1), 4, '0', STR_PAD_LEFT),
            'slug' => str($name)->slug()->toString(),
            'name' => $name, 'locality' => 'Victorville', 'region' => 'Victor Valley', 'reach' => 'local', 'kind' => 'Park',
            'activities' => ['Walk', 'Picnic'], 'access' => 'listed', 'research_note' => 'A research note.', 'internal_notes' => 'Secret staff note',
            'latitude' => 34.5, 'longitude' => -117.3, 'is_hidden' => false, ...$extra,
        ]);
        $this->givePlacePicture($record);

        return $record;
    }

    public function test_the_import_adds_every_record_in_progress_and_hidden_and_keeps_what_the_file_said_about_showing_it(): void
    {
        $this->artisan('outings:import', ['--dry-run' => true])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, Outing::count());

        $rows = json_decode((string) file_get_contents(resource_path('data/outdoors/outings.json')), true);
        $this->artisan('outings:import')->assertSuccessful();

        $this->assertSame(count($rows), Outing::count());
        // Nothing is shown until an administrator makes it Public; the file's own answer is kept for the review.
        $this->assertSame(0, Outing::where('is_hidden', false)->count());
        $this->assertSame(count($rows), Outing::where('review_state', 'in_progress')->count());
        $this->assertSame(count(array_filter($rows, fn ($r) => $r['public'] && $r['access'] !== 'hold')), Outing::where('research_shown', true)->count());
        $this->assertSame(0, Outing::where('access', 'hold')->where('research_shown', true)->count());
        $this->assertSame([], Outing::where('research_shown', true)->whereNotIn('reach', ['local', 'nearby'])->pluck('source_id')->all());
        $this->assertNotNull(Outing::where('source_id', 'VV0001')->value('import_snapshot'));
        // Parents are linked.
        $withParent = count(array_filter($rows, fn ($r) => $r['parent']));
        $this->assertSame($withParent, Outing::whereNotNull('parent_id')->count());

        // A second run adds nothing and does not undo an edit.
        Outing::where('source_id', 'VV0001')->update(['summary' => 'Edited by hand.']);
        $this->artisan('outings:import')->expectsOutputToContain('Added 0 records')->assertSuccessful();
        $this->assertSame('Edited by hand.', Outing::where('source_id', 'VV0001')->value('summary'));
    }

    public function test_the_seed_keeps_nothing_taken_from_google_maps_and_has_no_gap_in_its_links(): void
    {
        $rows = json_decode((string) file_get_contents(resource_path('data/outdoors/outings.json')), true);
        $ids = array_column($rows, 'source_id');

        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('gateway_victorville_min', $row);
            $this->assertArrayNotHasKey('forecasts', $row);
            $this->assertTrue($row['parent'] === null || in_array($row['parent'], $ids, true), "{$row['source_id']} has a parent that is not in the file");
            foreach ($row['related'] as $related) {
                $this->assertContains($related, $ids);
            }
            $this->assertTrue($row['access'] !== 'hold' || $row['public'] === false, "{$row['source_id']} is held and public");
        }
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'slug'))));
    }

    public function test_the_list_sends_visible_records_and_leaves_out_hidden_held_and_internal_things(): void
    {
        $park = $this->outing('Mojave Narrows');
        $this->outing('Lake Trail', ['parent_id' => $park->id, 'kind' => 'Trail', 'miles' => 2.5, 'distance_basis' => 'loop']);
        $this->outing('Hidden Park', ['is_hidden' => true]);
        $this->outing('Closed Trail', ['access' => 'hold']);

        $this->get('/outdoors')->assertOk()->assertInertia(function (Assert $page) {
            $page->component('outdoors/index')->has('outings', 1)
                ->where('outings.0.name', 'Mojave Narrows')
                ->where('outings.0.parts', 1)
                ->where('outings.0.access_label', 'Listed as open')
                ->where('outings.0.summary', null);
        });

        $body = $this->get('/outdoors')->getContent();
        foreach (['Secret staff note', 'Hidden Park', 'Closed Trail', '34.5', 'T0001'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }

    public function test_a_page_shows_its_parts_the_research_note_and_a_map_link_without_the_staff_fields(): void
    {
        $park = $this->outing('Mojave Narrows', ['map_search' => 'Mojave Narrows Regional Park, Victorville, CA', 'sources' => [['label' => 'County', 'url' => 'https://example.org/park'], ['label' => 'Bad', 'url' => 'javascript:alert(1)']]]);
        $this->outing('Lake Trail', ['parent_id' => $park->id, 'kind' => 'Trail', 'miles' => 2.5, 'distance_basis' => 'loop']);

        $this->get('/outdoors/mojave-narrows')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('outdoors/show')->where('outing.name', 'Mojave Narrows')->where('outing.research_note', 'A research note.')
            ->where('outing.children.0.name', 'Lake Trail')->where('outing.children.0.length', '2.5 miles loop')
            ->where('outing.maps_url', 'https://www.google.com/maps/search/?api=1&query=Mojave%20Narrows%20Regional%20Park%2C%20Victorville%2C%20CA')
            ->has('outing.sources', 1)->where('outing.sources.0.url', 'https://example.org/park')
            ->missing('outing.internal_notes')->missing('outing.latitude')->missing('outing.source_id')->missing('outing.id'));

        $this->get('/outdoors/lake-trail')->assertOk()->assertInertia(fn (Assert $page) => $page->where('outing.parent.slug', 'mojave-narrows'));
    }

    public function test_a_hidden_or_held_record_is_a_404_even_when_its_address_is_known(): void
    {
        $this->outing('Hidden Park', ['is_hidden' => true]);
        $this->outing('Closed Trail', ['access' => 'hold']);

        $this->get('/outdoors/hidden-park')->assertNotFound();
        $this->get('/outdoors/closed-trail')->assertNotFound();
        $this->get('/outdoors/nothing-here')->assertNotFound();
    }

    public function test_a_held_record_that_an_editor_unhid_still_is_not_shown(): void
    {
        $this->outing('Closed Trail', ['access' => 'hold', 'is_hidden' => false]);

        $this->get('/outdoors')->assertInertia(fn (Assert $page) => $page->has('outings', 0));
        $this->get('/outdoors/closed-trail')->assertNotFound();
    }

    public function test_a_child_whose_parent_is_hidden_is_still_a_card_of_its_own(): void
    {
        $parent = $this->outing('Hidden Park', ['is_hidden' => true]);
        $this->outing('Lone Trail', ['parent_id' => $parent->id, 'kind' => 'Trail']);

        $this->get('/outdoors')->assertInertia(fn (Assert $page) => $page->has('outings', 1)->where('outings.0.name', 'Lone Trail'));
    }

    public function test_the_public_pages_are_open_while_the_site_is_private_only_to_people_who_are_signed_in(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/outdoors')->assertRedirect(route('login'));
    }

    public function test_the_activities_page_links_hiking_to_the_outdoors_list(): void
    {
        $this->get('/activities')->assertOk();
        $this->assertSame('/outdoors?activity=Hike', route('outdoors.index', ['activity' => 'Hike'], absolute: false));
    }
}
