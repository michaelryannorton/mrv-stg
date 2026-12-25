<?php

namespace Tests\Feature\Museums;

use App\Models\Listing;
use App\Models\User;
use App\Support\Listings\ListingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The museums import, what the public pages are sent, and who can reach them. The records are those of resources/data/museums/museums.json. */
class MuseumsTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests are about what a page says. The rule that an open site lists only a museum with a shown picture is in MuseumPicturesTest.
        config(['app.invite_only' => false]);
    }

    private function import(): void
    {
        $this->artisan('museums:import', ['--no-pictures' => true])->assertSuccessful();
        $this->publishImported(Listing::class);
        Listing::where('collection', Listing::MUSEUMS)->get()->each(fn (Listing $l) => $this->givePicture($l));
    }

    public function test_the_import_adds_every_museum_and_a_second_run_changes_nothing(): void
    {
        $count = count(json_decode((string) file_get_contents(resource_path('data/museums/museums.json')), true));

        $this->import();
        $this->assertSame($count, Listing::where('collection', Listing::MUSEUMS)->count());

        Listing::where('slug', 'victor-valley-museum')->update(['summary' => 'Edited by a person.']);
        $this->import();

        $this->assertSame($count, Listing::count());
        $this->assertSame('Edited by a person.', Listing::where('slug', 'victor-valley-museum')->value('summary'));
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->artisan('museums:import', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Listing::count());
    }

    public function test_the_list_is_sent_a_fixed_set_of_fields_and_never_the_research(): void
    {
        $this->import();

        $this->get('/museums')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('museums/index')
            ->has('museums', Listing::count())
            ->has('museums.0', fn (Assert $card) => $card
                ->hasAll(['slug', 'name', 'community', 'category', 'topic', 'topic_label', 'summary', 'visit_mode', 'visit_label', 'access', 'notice', 'cost', 'hours', 'picture', 'point'])
                ->etc()));

        $card = app(ListingDirectory::class)->cards(Listing::MUSEUMS)[0];
        foreach (['research', 'internal_notes', 'latitude', 'longitude', 'source_id', 'updated_by', 'tier'] as $private) {
            $this->assertArrayNotHasKey($private, $card);
        }
    }

    public function test_the_detail_page_has_no_internal_fields_and_the_text_is_plain(): void
    {
        $this->import();
        Listing::where('slug', 'victor-valley-museum')->update(['internal_notes' => 'secret note', 'phone' => '760-995-8770']);

        $response = $this->get('/museums/victor-valley-museum')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('museums/show')
            ->where('museum.name', 'Victor Valley Museum')
            ->where('museum.phone_link', 'tel:+17609958770')
            ->where('museum.cost', '$10 adult')
            ->missing('museum.research')
            ->missing('museum.internal_notes')
            ->missing('museum.latitude')
            ->missing('museum.longitude'));

        $this->assertStringNotContainsString('secret note', $response->getContent());
    }

    public function test_a_hidden_or_unknown_museum_is_a_404(): void
    {
        $this->import();
        Listing::where('slug', 'victor-valley-museum')->update(['is_hidden' => true]);

        $this->get('/museums/victor-valley-museum')->assertNotFound();
        $this->get('/museums/no-such-museum')->assertNotFound();
        $this->get('/museums')->assertInertia(fn (Assert $page) => $page->has('museums', Listing::count() - 1));
    }

    public function test_an_unknown_admission_is_never_shown_as_free(): void
    {
        $this->import();

        $unknown = Listing::where('admission_kind', 'unknown')->pluck('slug');
        $this->assertNotEmpty($unknown);
        $cards = collect(app(ListingDirectory::class)->cards(Listing::MUSEUMS))->keyBy('slug');
        foreach ($unknown as $slug) {
            $this->assertSame('Not confirmed', $cards[$slug]['cost'], $slug);
        }
        $this->assertNotContains('Free', collect(Listing::where('admission_kind', 'paid')->pluck('slug'))->map(fn ($s) => $cards[$s]['cost'])->all());
    }

    public function test_a_place_a_visitor_cannot_walk_into_says_so_and_offers_no_map(): void
    {
        $this->import();

        $base = app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'air-force-flight-test-museum');
        $this->assertSame('Not open to the general public', $base['notice']);
        $this->assertSame('limited', $base['access']);
        $this->assertNull($base['maps_url']);

        $closed = app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'desert-discovery-center');
        $this->assertSame('Closed, no reopening date', $closed['notice']);
        $this->assertNull($closed['maps_url']);

        $open = app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'california-route-66-museum');
        $this->assertNull($open['notice']);
        $this->assertStringStartsWith('https://www.google.com/maps/search/', $open['maps_url']);
    }

    public function test_the_cards_list_open_places_before_closed_ones(): void
    {
        $this->import();

        $cards = app(ListingDirectory::class)->cards(Listing::MUSEUMS);
        $order = array_map(fn (array $c) => ['walk_in' => 1, 'call_ahead' => 2, 'limited' => 3][$c['access']], $cards);
        $sorted = $order;
        sort($sorted);

        $this->assertSame($sorted, $order);
        $this->assertSame('limited', end($cards)['access']);
    }

    public function test_only_web_addresses_reach_a_link(): void
    {
        $this->import();
        Listing::where('slug', 'victor-valley-museum')->update(['sources' => [
            ['label' => 'good', 'url' => 'https://example.org/page'],
            ['label' => 'bad', 'url' => 'javascript:alert(1)'],
        ]]);

        $detail = app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'victor-valley-museum');

        $this->assertSame([['label' => 'good', 'url' => 'https://example.org/page']], $detail['sources']);
    }

    public function test_every_museum_page_renders_with_its_own_name(): void
    {
        $this->import();

        foreach (Listing::pluck('name', 'slug') as $slug => $name) {
            $this->get("/museums/{$slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('museums/show')
                ->where('museum.name', $name));
        }
    }

    public function test_times_are_shown_in_twelve_hour_form_and_the_words_around_them_are_kept(): void
    {
        $this->assertSame('Mon–Sat 10 a.m.–4 p.m.; Sun 11 a.m.–3 p.m.', ListingDirectory::readableHours('Mon–Sat 10:00–16:00; Sun 11:00–15:00'));
        $this->assertSame('Tue–Sat 9 a.m.–5 p.m.; last entry 4:45 p.m.', ListingDirectory::readableHours('Tue–Sat 09:00–17:00; last entry 16:45'));
        $this->assertSame('Sun noon–4 p.m.; Thu 11 a.m.–8 p.m.', ListingDirectory::readableHours('Sun 12:00–16:00; Thu 11:00–20:00'));
        $this->assertSame('Daily sunrise–sunset', ListingDirectory::readableHours('Daily sunrise–sunset'));
        $this->assertSame('Mon–Thu 9 a.m.–9 p.m.; Fri 9 a.m.–2 p.m., campus hours', ListingDirectory::readableHours('Mon–Thu 09:00–21:00; Fri 09:00–14:00, campus hours'));
    }

    public function test_the_invite_only_gate_covers_the_pages(): void
    {
        $this->import();
        config(['app.invite_only' => true]);

        $this->get('/museums')->assertRedirect(route('login'));
        $this->get('/museums/victor-valley-museum')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create()->assignRole('organization_manager'));
        $this->get('/museums')->assertOk();
    }

    public function test_the_routes_reach_a_signed_out_visitor_and_the_menu_names_them(): void
    {
        $reachable = array_merge(config('ziggy.groups.sign_in'), config('ziggy.groups.public'));

        foreach (['museums.index', 'museums.show'] as $name) {
            $this->assertTrue(Route::has($name));
            $this->assertContains($name, $reachable);
        }
        $this->assertStringContainsString("route: 'museums.index'", (string) file_get_contents(resource_path('js/components/mrv/navigation.ts')));
    }
}
