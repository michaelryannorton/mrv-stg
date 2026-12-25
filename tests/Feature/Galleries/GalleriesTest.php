<?php

namespace Tests\Feature\Galleries;

use App\Models\Gallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** Art galleries: what the import adds, and what the public pages send and leave out. */
class GalleriesTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    /** @param  array<string, mixed>  $extra */
    private function gallery(string $name, array $extra = []): Gallery
    {
        $record = Gallery::create([
            'source_id' => 'T'.str_pad((string) (Gallery::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'city' => 'Joshua Tree', 'area' => 'Morongo Basin', 'kind' => 'gallery', 'state' => 'gallery_candidate', 'venue_type' => 'Nonprofit gallery',
            'location' => '61675 Twentynine Palms Hwy', 'hours_note' => 'Fri–Sun noon–5', 'visit' => 'posted', 'focus' => 'Local art',
            'phone' => '760-974-9470', 'email' => 'info@example.org', 'show_contact' => true, 'editorial_note' => 'Secret editorial note',
            'verification_note' => 'Secret verification note', 'internal_notes' => 'Secret staff note', 'latitude' => 34.1, 'longitude' => -116.3,
            'is_hidden' => false, ...$extra,
        ]);
        $this->givePlacePicture($record);

        return $record;
    }

    public function test_the_import_adds_every_record_shows_only_the_first_set_and_never_a_hold(): void
    {
        $this->artisan('galleries:import', ['--dry-run' => true])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, Gallery::count());

        $rows = json_decode((string) file_get_contents(resource_path('data/galleries/galleries.json')), true);
        $this->artisan('galleries:import')->assertSuccessful();

        $this->assertSame(count($rows), Gallery::count());
        // Nothing is shown until an administrator makes it Public; the file's own answer is kept for the review.
        $this->assertSame(0, Gallery::where('is_hidden', false)->count());
        $this->assertSame(count($rows), Gallery::where('review_state', 'in_progress')->count());
        $this->assertSame(count(array_filter($rows, fn ($r) => $r['public'])), Gallery::where('research_shown', true)->count());
        $this->assertSame([], Gallery::where('research_shown', true)->whereNotIn('state', ['gallery_candidate', 'adjacent_candidate', 'program'])->pluck('source_id')->all());
        $this->assertSame([], Gallery::where('research_shown', true)->whereNotIn('area', ['Victor Valley', 'Mountains', 'Barstow', 'Antelope Valley', 'Morongo Basin', 'Inland Empire'])->pluck('source_id')->all());
        $this->assertSame(26, Gallery::where('research_shown', true)->where('area', 'Inland Empire')->count());
        // Every record starts marked as not confirmed, and a personal address is kept for staff only.
        $this->assertSame(0, Gallery::where('needs_check', false)->count());
        $this->assertSame(0, Gallery::where('email', 'like', '%@gmail.%')->where('show_contact', true)->count());
        $this->assertSame(count(array_filter($rows, fn ($r) => $r['parent'])), Gallery::whereNotNull('parent_id')->count());

        Gallery::where('source_id', 'GA-008')->update(['summary' => 'Edited by hand.']);
        $this->artisan('galleries:import')->expectsOutputToContain('Added 0 records')->assertSuccessful();
        $this->assertSame('Edited by hand.', Gallery::where('source_id', 'GA-008')->value('summary'));
    }

    public function test_the_seed_has_no_gaps_and_the_four_repeats_of_other_pages_are_not_shown(): void
    {
        $rows = json_decode((string) file_get_contents(resource_path('data/galleries/galleries.json')), true);
        $ids = array_column($rows, 'source_id');

        $this->assertSame(count($rows), count(array_unique($ids)));
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'slug'))));
        foreach ($rows as $row) {
            $this->assertTrue($row['parent'] === '' || in_array($row['parent'], $ids, true), "{$row['source_id']} has a parent that is not in the file");
            $this->assertTrue(! $row['public'] || in_array($row['state'], ['gallery_candidate', 'adjacent_candidate', 'program'], true));
        }
        $byId = array_column($rows, null, 'source_id');
        foreach (['GA-031', 'GA-032', 'GA-025', 'GA-060'] as $id) {
            $this->assertFalse($byId[$id]['public'], "{$id} is already on another page");
        }
        $this->assertTrue($byId['GA-034']['public']);
        $this->assertSame('moah-cedar', $byId['GA-034']['elsewhere_slug']);
    }

    public function test_the_list_sends_visible_records_in_groups_and_leaves_out_hidden_and_never_shown_ones_and_every_internal_field(): void
    {
        $this->gallery('Joshua Tree Gallery');
        $this->gallery('Art Walk Group', ['kind' => 'program', 'state' => 'program', 'venue_type' => 'Art walk']);
        $this->gallery('Hidden Gallery', ['is_hidden' => true]);
        $this->gallery('Held Gallery', ['state' => 'hold']);
        $this->gallery('Old Gallery', ['state' => 'historical']);
        $this->gallery('Pitzer Group', ['state' => 'group']);

        $this->get('/galleries')->assertOk()->assertInertia(fn (Assert $page) => $page->component('galleries/index')->has('galleries', 2)
            ->where('galleries.0.name', 'Joshua Tree Gallery')->where('galleries.0.visit_label', 'Hours posted by the gallery')
            ->where('galleries.1.name', 'Art Walk Group')->where('galleries.1.kind', 'program'));

        $body = $this->get('/galleries')->getContent();
        foreach (['Secret editorial note', 'Secret verification note', 'Secret staff note', 'Hidden Gallery', 'Held Gallery', 'Old Gallery', 'Pitzer Group', '34.1', 'T0001', 'info@example.org', '760-974-9470'] as $leak) {
            $this->assertStringNotContainsString($leak, $body);
        }
    }

    public function test_a_page_shows_its_contact_sources_and_map_link_and_none_of_the_staff_fields(): void
    {
        $this->gallery('Joshua Tree Gallery', ['sources' => [['label' => 'Gallery', 'url' => 'https://example.org/jt'], ['label' => 'Bad', 'url' => 'javascript:alert(1)']]]);

        $this->get('/galleries/joshua-tree-gallery')->assertOk()->assertInertia(fn (Assert $page) => $page->component('galleries/show')
            ->where('gallery.name', 'Joshua Tree Gallery')->where('gallery.phone', '760-974-9470')->where('gallery.phone_link', 'tel:+17609749470')
            ->where('gallery.email', 'info@example.org')
            ->where('gallery.maps_url', 'https://www.google.com/maps/search/?api=1&query=Joshua%20Tree%20Gallery%2C%2061675%20Twentynine%20Palms%20Hwy%2C%20Joshua%20Tree%2C%20CA')
            ->has('gallery.sources', 1)->where('gallery.sources.0.url', 'https://example.org/jt')
            ->missing('gallery.internal_notes')->missing('gallery.editorial_note')->missing('gallery.verification_note')->missing('gallery.latitude')
            ->missing('gallery.source_id')->missing('gallery.id')->missing('gallery.show_contact'));
    }

    public function test_a_personal_contact_is_never_sent_and_a_program_has_no_map_link(): void
    {
        $this->gallery('Studio', ['show_contact' => false, 'phone' => '323-555-0100', 'email' => 'artist@gmail.com']);
        $this->gallery('Art Walk', ['kind' => 'program', 'state' => 'program']);

        $this->get('/galleries/studio')->assertInertia(fn (Assert $page) => $page->where('gallery.phone', null)->where('gallery.phone_link', null)->where('gallery.email', null));
        $this->assertStringNotContainsString('artist@gmail.com', $this->get('/galleries/studio')->getContent());
        $this->get('/galleries/art-walk')->assertInertia(fn (Assert $page) => $page->where('gallery.maps_url', null));
    }

    public function test_a_place_also_on_the_museums_page_links_to_it(): void
    {
        $this->gallery('Art In Residence', ['kind' => 'program', 'state' => 'program', 'elsewhere_kind' => 'museum', 'elsewhere_slug' => 'moah-cedar']);

        $this->get('/galleries/art-in-residence')->assertInertia(fn (Assert $page) => $page
            ->where('gallery.elsewhere.label', 'Also on the Museums page')->where('gallery.elsewhere.route', 'museums.show')->where('gallery.elsewhere.slug', 'moah-cedar'));
    }

    public function test_a_hidden_held_or_never_shown_record_is_a_404_even_when_not_hidden(): void
    {
        $this->gallery('Hidden Gallery', ['is_hidden' => true]);
        foreach (['hold', 'historical', 'group', 'related'] as $state) {
            $this->gallery("A {$state} record", ['state' => $state, 'is_hidden' => false]);
            $this->get('/galleries/a-'.$state.'-record')->assertNotFound();
        }
        $this->get('/galleries/hidden-gallery')->assertNotFound();
        $this->get('/galleries/nothing-here')->assertNotFound();
        $this->get('/galleries')->assertInertia(fn (Assert $page) => $page->has('galleries', 0));
    }

    public function test_a_part_links_to_its_place_and_a_place_lists_its_parts(): void
    {
        $parent = $this->gallery('Campus Galleries');
        $this->gallery('North Gallery', ['parent_id' => $parent->id]);

        $this->get('/galleries/north-gallery')->assertInertia(fn (Assert $page) => $page->where('gallery.parent.slug', 'campus-galleries'));
        $this->get('/galleries/campus-galleries')->assertInertia(fn (Assert $page) => $page->where('gallery.parts.0.name', 'North Gallery'));
    }

    public function test_the_page_follows_the_invite_only_gate(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/galleries')->assertRedirect(route('login'));
    }
}
