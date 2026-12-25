<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use App\Models\User;
use App\Services\Places\Geocoder;
use App\Support\Markets\MarketDirectory;
use App\Support\Markets\MarketForm;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The import, what the public page is sent, and the dashboard screens. */
class MarketsTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    private const SAVED_RESPONSE = 'tests/Fixtures/markets/farmers_markets.json';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        CarbonImmutable::setTestNow('2026-12-08 20:00:00 UTC');
        $this->travelTo('2026-12-08 20:00:00 UTC');
    }

    private function import(array $options = []): void
    {
        $this->artisan('markets:import', ['--file' => base_path(self::SAVED_RESPONSE), ...$options])->assertSuccessful();
        $this->publishImported(Market::class);
        Market::query()->each(fn (Market $m) => $this->givePlacePicture($m));
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn (User $user) => $user->assignRole($role));
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return array_replace([
            'name' => 'Test Market',
            'city' => 'Hesperia',
            'region' => 'Victor Valley',
            'venue_name' => 'The Park',
            'address' => '1 Main St',
            'latitude' => '',
            'longitude' => '',
            'seasons' => [['kind' => 'all_year', 'days' => [['day' => 'Saturday', 'opens' => '09:00', 'closes' => '13:00']]]],
            'links' => [],
            'programs' => ['ebt' => 'yes', 'market_match' => 'no'],
            'products' => 'fresh produce, honey',
        ], $changes);
    }

    private function geocoder(?array $answer, bool $broken = false): object
    {
        $fake = new class($answer, $broken) implements Geocoder
        {
            public array $asked = [];

            public function __construct(private ?array $answer, private bool $broken) {}

            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                $this->asked[] = $address;

                return $this->broken ? throw new RuntimeException('down') : $this->answer;
            }
        };
        $this->app->instance(Geocoder::class, $fake);

        return $fake;
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->import(['--dry-run' => true]);

        $this->assertSame(0, Market::count());
    }

    public function test_the_import_adds_the_saved_markets_once_and_never_overwrites_an_edit(): void
    {
        $this->import();

        $this->assertSame(14, Market::count());
        $this->assertSame(6, Market::where('needs_check', true)->count());
        $this->assertSame(14, Market::whereNotNull('latitude')->whereNotNull('longitude')->count());

        Market::where('slug', 'hesperia-community-farmers-market')->update(['name' => 'Renamed']);
        $this->import();

        $this->assertSame(14, Market::count());
        $this->assertSame('Renamed', Market::where('slug', 'hesperia-community-farmers-market')->value('name'));
    }

    public function test_visitors_get_rewritten_flag_reasons_and_staff_keep_the_research_notes(): void
    {
        $this->import();

        $cards = collect(app(MarketDirectory::class)->cards());
        $read = $cards->flatMap(fn (array $c) => [$c['status_note'], $c['schedule_summary']])->filter()->implode("\n");
        $this->assertDoesNotMatchRegularExpression('/publish|launch|provisional|display|label|current sources|final confirmation|local calendar/i', $read);
        foreach (["Barstows' High Desert Farmers Market", 'Rim of the World Farmers Market'] as $unconfirmed) {
            foreach (['2026-12-08', '2027-05-01'] as $day) {
                $this->assertNull(collect(app(MarketDirectory::class)->cards($day))->firstWhere('name', $unconfirmed)['season_note']);
            }
        }

        $barstow = Market::where('slug', 'barstows-high-desert-farmers-market')->first();
        $this->assertStringContainsString('do not publish specific times', $barstow->internal_notes);
        $this->assertStringContainsString('Do not publish a definitive season', $barstow->internal_notes);
    }

    public function test_a_flag_reason_that_changed_since_it_was_rewritten_is_kept_and_shown(): void
    {
        $rows = json_decode(file_get_contents(base_path(self::SAVED_RESPONSE)), true);
        foreach ($rows as &$row) {
            if ($row['slug'] === 'barstows-high-desert-farmers-market') {
                $row['status_note'] = 'The market moved to Saturdays.';
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'markets');
        file_put_contents($file, json_encode($rows));

        $this->artisan('markets:import', ['--file' => $file])
            ->expectsOutputToContain('(visitors will read: The market moved to Saturdays.)')
            ->assertSuccessful();

        $this->assertSame('The market moved to Saturdays.', Market::where('slug', 'barstows-high-desert-farmers-market')->value('check_note'));
        unlink($file);
    }

    public function test_an_unreadable_file_is_refused(): void
    {
        $this->artisan('markets:import', ['--file' => base_path('nothing.json')])->assertFailed();
    }

    public function test_the_page_is_sent_only_the_listed_fields(): void
    {
        $this->import();

        $this->get('/farmers-markets')->assertOk()->assertInertia(function (Assert $page) {
            $page->component('markets/index')->has('markets', 14);
            foreach ($page->toArray()['props']['markets'] as $card) {
                $this->assertSame([
                    'id', 'name', 'city', 'region', 'latitude', 'longitude', 'schedule_summary', 'venue_name', 'address',
                    'description_short', 'official_url', 'verification_status', 'status_note', 'product_categories',
                    'assistance_programs', 'social_accounts', 'season_note', 'checked_label', 'picture',
                ], array_keys($card));
            }
        });
    }

    public function test_the_imported_page_reads_as_before_and_says_which_markets_are_out_of_season(): void
    {
        $this->import();
        $saved = collect(json_decode(file_get_contents(base_path(self::SAVED_RESPONSE)), true))->keyBy('name');

        $cards = collect($this->get('/farmers-markets')->inertiaProps('markets'));

        // The three schedule lines that were research notes are rewritten; the others are as they were.
        $reworded = [
            "Barstows' High Desert Farmers Market" => 'Tuesdays · season and closing time not confirmed',
            'Rim of the World Farmers Market' => 'Sundays · 10 AM–3 PM · season dates not confirmed',
            'Tudor House Market & Music' => 'Wednesdays · 3–7 PM',
        ];
        foreach ($cards as $card) {
            $was = $saved[$card['name']];
            $this->assertSame($reworded[$card['name']] ?? $was['schedule_summary'], $card['schedule_summary']);
            $this->assertSame($was['verification_status'] !== 'verified', $card['verification_status'] !== 'verified');
            $this->assertSame('Details last checked September 2026', $card['checked_label']);
        }
        $this->assertSame(5, $cards->whereNotNull('season_note')->count());
        $this->assertSame(
            'The 2026 season ended October 29. Next season’s dates are not listed yet.',
            $cards->firstWhere('name', 'The BLVD Market')['season_note'],
        );
        // The badge test the card applies finds the same markets as before.
        $badge = fn (array $m) => collect(is_string($m['assistance_programs']) ? json_decode($m['assistance_programs'], true) : $m['assistance_programs'])
            ->contains(fn (array $p) => preg_match('/ebt|calfresh|snap/i', $p['program']) && preg_match('/accept|particip/i', $p['status']));
        $this->assertSame($saved->filter($badge)->keys()->sort()->values()->all(), $cards->filter($badge)->pluck('name')->sort()->values()->all());
    }

    public function test_hidden_markets_and_unsafe_links_do_not_reach_the_page(): void
    {
        $this->import();
        $first = Market::orderBy('id')->first();
        $first->update(['is_hidden' => true]);
        Market::orderBy('id')->skip(1)->first()->update(['website' => 'javascript:alert(1)', 'links' => [['platform' => 'x', 'url' => 'data:text/html,1']]]);

        $cards = collect($this->get('/farmers-markets')->inertiaProps('markets'));

        $this->assertCount(13, $cards);
        $this->assertNull($cards->firstWhere('id', $first->id));
        $second = $cards->firstWhere('id', Market::orderBy('id')->skip(1)->value('id'));
        $this->assertNull($second['official_url']);
        $this->assertSame([], $second['social_accounts']);
    }

    public function test_only_administrators_and_editors_reach_the_screens(): void
    {
        $this->import();
        $market = Market::first();
        $addresses = ['/manage/markets', '/manage/markets/create', "/manage/markets/{$market->id}"];

        foreach ($addresses as $address) {
            $this->get($address)->assertRedirect('/login');
        }
        foreach (['curator', 'artist'] as $role) {
            $user = $this->user($role);
            foreach ($addresses as $address) {
                $this->actingAs($user)->get($address)->assertForbidden();
            }
            $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form())->assertForbidden();
            $this->actingAs($user)->post('/manage/markets', $this->form())->assertForbidden();
            $this->actingAs($user)->post("/manage/markets/{$market->id}/checked")->assertForbidden();
        }
        foreach (['administrator', 'editor'] as $role) {
            $user = $this->user($role);
            foreach ($addresses as $address) {
                $this->actingAs($user)->get($address)->assertOk();
            }
        }
        $this->assertSame(14, Market::count());
    }

    public function test_adding_a_market_looks_up_its_address_and_puts_it_on_the_page(): void
    {
        $geocoder = $this->geocoder(['latitude' => 34.4, 'longitude' => -117.3, 'matched_address' => null]);

        $this->actingAs($this->user('editor'))->post('/manage/markets', $this->form(['website' => 'example.org/market']))
            ->assertSessionHasNoErrors();

        $market = Market::sole();
        $this->assertSame(['1 Main St, Hesperia, CA'], $geocoder->asked);
        $this->assertSame('test-market-hesperia', $market->slug);
        $this->assertSame(34.4, $market->latitude);
        $this->assertSame('https://example.org/market', $market->website);
        // A new market starts In progress and is not on the page until an administrator makes it Public.
        $this->assertSame('in_progress', $market->review_state);
        $this->assertSame([], $this->get('/farmers-markets')->inertiaProps('markets'));
        $market->update(['review_state' => 'public']);
        // An open site lists a market only with a picture that may be shown.
        $this->assertSame([], $this->get('/farmers-markets')->inertiaProps('markets'));
        $this->givePlacePicture($market);

        $card = $this->get('/farmers-markets')->inertiaProps('markets')[0];
        $this->assertSame('Saturdays · 9 AM–1 PM · Year-round', $card['schedule_summary']);
        $this->assertSame(['fresh produce', 'honey'], $card['product_categories']);
        $this->assertSame([['program' => 'CalFresh / SNAP EBT', 'status' => 'accepted']], $card['assistance_programs']);
    }

    public function test_the_map_point_is_kept_unless_the_address_changes_or_numbers_are_typed(): void
    {
        $geocoder = $this->geocoder(['latitude' => 35.0, 'longitude' => -117.0, 'matched_address' => null]);
        $user = $this->user('editor');
        $this->actingAs($user)->post('/manage/markets', $this->form(['latitude' => '34.1234567', 'longitude' => '-117.7654321']));
        $market = Market::sole();
        $same = ['latitude' => '34.1234567', 'longitude' => '-117.7654321'];

        $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form($same));
        $this->assertSame([], $geocoder->asked);
        $this->assertSame(34.1234567, $market->fresh()->latitude);

        $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form([...$same, 'address' => '2 Oak St, Hesperia']));
        $this->assertSame(['2 Oak St, Hesperia'], $geocoder->asked);
        $this->assertSame(35.0, $market->fresh()->latitude);

        $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form(['address' => '3 Elm St', 'latitude' => '34.5', 'longitude' => '-117.5']));
        $this->assertCount(1, $geocoder->asked);
        $this->assertSame(34.5, $market->fresh()->latitude);
    }

    public function test_a_failed_lookup_still_saves_the_rest(): void
    {
        foreach ([[null, false], [null, true]] as [$answer, $broken]) {
            Market::query()->delete();
            $this->geocoder($answer, $broken);

            $this->actingAs($this->user('editor'))->post('/manage/markets', $this->form())->assertSessionHas('error');

            $this->assertSame('Test Market', Market::sole()->name);
            $this->assertNull(Market::sole()->latitude);
        }
    }

    public function test_a_failed_lookup_keeps_the_point_the_market_already_had(): void
    {
        $user = $this->user('editor');
        $this->geocoder(['latitude' => 34.4, 'longitude' => -117.3, 'matched_address' => null]);
        $this->actingAs($user)->post('/manage/markets', $this->form());
        $market = Market::sole();

        foreach ([[null, false], [null, true]] as [$answer, $broken]) {
            $this->geocoder($answer, $broken);

            $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form(['address' => '9 Pine St, Hesperia', 'latitude' => '34.4', 'longitude' => '-117.3']))
                ->assertSessionHas('error', fn (string $message) => str_contains($message, 'the old point is still used'));

            $fresh = $market->fresh();
            $this->assertSame('9 Pine St, Hesperia', $fresh->address);
            $this->assertSame(34.4, $fresh->latitude);
            $this->assertSame(-117.3, $fresh->longitude);

            $this->actingAs($user)->put("/manage/markets/{$market->id}", $this->form(['address' => '1 Main St, Hesperia', 'latitude' => '34.4', 'longitude' => '-117.3']));
        }
    }

    public function test_what_is_typed_is_checked(): void
    {
        $this->geocoder(null);
        $user = $this->user('editor');
        $season = fn (array $changes) => ['seasons' => [array_replace(['kind' => 'all_year', 'days' => [['day' => 'Saturday', 'opens' => '09:00', 'closes' => '13:00']]], $changes)]];

        foreach ([
            'name' => ['name' => ''],
            'city' => ['city' => ''],
            'region' => ['region' => 'Elsewhere'],
            'seasons' => ['seasons' => []],
            'seasons.0.days.0.closes' => $season(['days' => [['day' => 'Saturday', 'opens' => '13:00', 'closes' => '09:00']]]),
            'seasons.0.from' => $season(['kind' => 'yearly', 'from' => '02-30', 'to' => '03-31']),
            'seasons.0.to' => $season(['kind' => 'dated', 'from' => '2027-05-02', 'to' => '2027-05-01']),
            'website' => ['website' => 'javascript:alert(1)'],
            'links.facebook' => ['links' => ['facebook' => 'ftp://example.org']],
            'checked_on' => ['checked_on' => '2026-12-09'],
            'latitude' => ['latitude' => '0', 'longitude' => '-117'],
        ] as $field => $changes) {
            $this->actingAs($user)->post('/manage/markets', $this->form($changes))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Market::count());
    }

    public function test_saving_an_imported_market_unchanged_keeps_what_visitors_see(): void
    {
        $this->import();
        $geocoder = $this->geocoder(null);
        $user = $this->user('administrator');
        $before = $this->get('/farmers-markets')->inertiaProps('markets');

        foreach (Market::all() as $market) {
            $values = MarketForm::values($market);
            $this->actingAs($user)->put("/manage/markets/{$market->id}", $values)->assertSessionHasNoErrors();
        }

        $after = $this->get('/farmers-markets')->inertiaProps('markets');
        // Products are saved with spaces instead of underscores, which the card showed already.
        $spaced = array_map(fn (array $c) => [...$c, 'product_categories' => str_replace('_', ' ', $c['product_categories'])], $before);
        $this->assertSame($spaced, $after);
        $this->assertSame([], $geocoder->asked);
    }

    public function test_marking_as_checked_sets_today_and_changes_nothing_else(): void
    {
        $this->import();
        $market = Market::where('needs_check', true)->first();

        $this->actingAs($this->user('editor'))->post("/manage/markets/{$market->id}/checked")->assertSessionHas('success');

        $this->assertSame('2026-12-08', $market->fresh()->checked_on->toDateString());
        $this->assertTrue($market->fresh()->needs_check);
    }

    public function test_the_list_shows_the_reasons_to_look_at_a_market_and_marks_the_hidden_ones(): void
    {
        $this->import();
        Market::query()->update(['checked_on' => '2026-12-01', 'needs_check' => false]);
        Market::where('slug', 'hesperia-community-farmers-market')->update(['needs_check' => true]);
        Market::where('slug', 'phelan-certified-farmers-market')->update(['is_hidden' => true, 'review_state' => 'hidden']);

        $rows = collect($this->actingAs($this->user('editor'))->get('/manage/markets')->inertiaProps('markets'));

        $this->assertSame(1, $rows->where('hidden', true)->count());
        $this->assertSame('Hidden', $rows->firstWhere('hidden', true)['stateLabel']);
        $this->assertSame(['Season ended'], $rows->firstWhere('name', 'The BLVD Market')['attention']);
        $this->assertSame(['Flagged'], $rows->firstWhere('name', 'Hesperia Community Farmers Market')['attention']);
    }

    public function test_the_regions_match_the_map_colors(): void
    {
        preg_match('/REGION_META: Record<string, string> = \{(.*?)\};/s', file_get_contents(resource_path('js/lib/mrv/markets.ts')), $m);
        preg_match_all("/^\s*'([^']+)':/m", $m[1], $names);

        $this->assertSame(MarketForm::REGIONS, $names[1]);
    }
}
