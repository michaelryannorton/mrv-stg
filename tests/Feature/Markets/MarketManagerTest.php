<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use App\Models\MarketAssignment;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Services\Places\Geocoder;
use App\Support\Account\AccountRemoval;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** Roles-work phase 2: a market's manager reaches the markets assigned to them and nothing else. */
class MarketManagerTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        CarbonImmutable::setTestNow('2026-12-15 20:00:00 UTC');
        $this->travelTo('2026-12-15 20:00:00 UTC');
        $this->artisan('markets:import', ['--file' => base_path('tests/Fixtures/markets/farmers_markets.json')])->assertSuccessful();
        $this->publishImported(Market::class);
        Market::query()->each(fn (Market $m) => $this->givePlacePicture($m));
        $this->app->instance(Geocoder::class, new class implements Geocoder
        {
            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                return ['latitude' => 34.4, 'longitude' => -117.3, 'matched_address' => null];
            }
        });
    }

    private function manager(Market ...$markets): User
    {
        $user = User::factory()->create()->assignRole('market_manager');
        foreach ($markets as $market) {
            MarketAssignment::create(['market_id' => $market->id, 'user_id' => $user->id, 'status' => 'active', 'started_at' => now()]);
        }

        return $user;
    }

    private function person(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** @return array<string, mixed> */
    private function form(Market $market, array $changes = []): array
    {
        return array_replace([
            'name' => $market->name,
            'city' => $market->city,
            'region' => 'Victor Valley',
            'venue_name' => 'New Park',
            'address' => $market->address,
            'latitude' => (string) $market->latitude,
            'longitude' => (string) $market->longitude,
            'seasons' => [['kind' => 'all_year', 'days' => [['day' => 'Sunday', 'opens' => '08:00', 'closes' => '12:00']]]],
            'links' => [],
            'programs' => ['ebt' => 'yes'],
            'products' => 'honey, eggs',
        ], $changes);
    }

    public function test_the_role_and_permission_exist_and_only_the_role_and_administrators_hold_it(): void
    {
        $this->assertTrue($this->manager()->can('market-page.edit'));
        $this->assertTrue($this->person('administrator')->can('market-page.edit'));
        foreach (['editor', 'curator', 'artist', 'organization_manager', 'resident'] as $role) {
            $this->assertFalse($this->person($role)->can('market-page.edit'), $role);
        }
    }

    public function test_a_manager_changes_an_assigned_market_and_it_is_live_at_once(): void
    {
        [$market] = Market::orderBy('id')->get();
        $user = $this->manager($market);

        $this->actingAs($user)->put(route('my-markets.update', $market), $this->form($market, ['products' => 'honey, eggs', 'venue_name' => 'New Park']))
            ->assertRedirect(route('my-markets.edit', $market))->assertSessionHas('success');

        $market->refresh();
        $this->assertSame('New Park', $market->venue_name);
        $this->assertSame(['honey', 'eggs'], $market->products);
        $this->assertSame($user->id, $market->updated_by);
        $card = collect($this->get('/farmers-markets')->inertiaProps('markets'))->firstWhere('id', $market->id);
        $this->assertSame(['honey', 'eggs'], $card['product_categories']);
    }

    public function test_the_fields_that_stay_with_editors_are_ignored_whatever_is_sent(): void
    {
        $market = Market::orderBy('id')->first();
        $market->update(['internal_notes' => 'call Pat', 'is_hidden' => false, 'needs_check' => false, 'check_note' => '', 'checked_on' => '2026-10-01']);
        $slug = $market->slug;
        $user = $this->manager($market);

        $this->actingAs($user)->put(route('my-markets.update', $market), $this->form($market, [
            'internal_notes' => 'changed', 'is_hidden' => true, 'needs_check' => true, 'check_note' => 'closed forever', 'checked_on' => '2026-12-15', 'slug' => 'taken-over',
        ]))->assertSessionHasNoErrors();

        $market->refresh();
        $this->assertSame('call Pat', $market->internal_notes);
        $this->assertFalse($market->is_hidden);
        $this->assertFalse($market->needs_check);
        $this->assertSame('', (string) $market->check_note);
        $this->assertSame('2026-10-01', $market->checked_on->toDateString());
        $this->assertSame($slug, $market->slug);
    }

    public function test_the_same_checks_apply_as_for_editors(): void
    {
        $market = Market::orderBy('id')->first();

        $this->actingAs($this->manager($market))->put(route('my-markets.update', $market), $this->form($market, ['name' => '', 'seasons' => []]))
            ->assertSessionHasErrors(['name', 'seasons']);
        $this->assertNotSame('', $market->fresh()->name);
    }

    public function test_the_edit_screen_never_sends_the_editors_notes_or_research_sources(): void
    {
        $market = Market::orderBy('id')->first();
        $market->update(['internal_notes' => 'secret note', 'sources' => [['name' => 'Research', 'url' => 'https://example.test/r']], 'needs_check' => true, 'is_hidden' => true]);

        $response = $this->actingAs($this->manager($market))->get(route('my-markets.edit', $market))->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('markets-admin/edit')
            ->where('values.internal_notes', '')
            ->where('market.sources', [])
            ->where('manager.flagged', true)
            ->where('manager.hidden', true));
        $this->assertStringNotContainsString('secret note', $response->getContent());
        $this->assertStringNotContainsString('example.test/r', $response->getContent());
    }

    public function test_a_manager_is_refused_a_market_that_is_not_theirs_in_every_way(): void
    {
        [$mine, $other] = Market::orderBy('id')->take(2)->get();
        $user = $this->manager($mine);

        $this->actingAs($user)->get(route('my-markets.edit', $other))->assertNotFound();
        $this->put(route('my-markets.update', $other), $this->form($other, ['venue_name' => 'Taken']))->assertNotFound();
        $this->post(route('my-markets.checked', $other))->assertNotFound();
        $this->assertNotSame('Taken', $other->fresh()->venue_name);
        $this->assertNull($other->fresh()->updated_by);
    }

    public function test_a_manager_reaches_no_other_working_screen(): void
    {
        $market = Market::first();
        $user = $this->manager($market);

        foreach (['/manage/markets', "/manage/markets/{$market->id}", '/manage/markets/create', '/admin/users', '/admin/events', '/content/pages', '/manage/arts/artworks', '/curate', '/my-artist-page'] as $address) {
            $this->actingAs($user)->get($address)->assertForbidden();
        }
        $this->put("/manage/markets/{$market->id}", $this->form($market))->assertForbidden();
        $this->post('/manage/markets', $this->form($market))->assertForbidden();
        $this->post("/manage/markets/{$market->id}/checked")->assertForbidden();
    }

    public function test_the_role_with_no_assignment_sees_an_empty_list_and_no_market(): void
    {
        $market = Market::first();
        $user = $this->manager();

        $this->actingAs($user)->get(route('my-markets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('markets-manager/index')->where('markets', []));
        $this->get(route('my-markets.edit', $market))->assertNotFound();
    }

    public function test_an_assignment_reaches_nothing_once_it_has_ended_or_the_role_is_gone(): void
    {
        [$ended, $roleless] = Market::orderBy('id')->take(2)->get();
        $user = $this->manager($ended, $roleless);
        MarketAssignment::where('market_id', $ended->id)->update(['status' => 'ended', 'ended_at' => now()]);

        $this->actingAs($user)->get(route('my-markets.edit', $ended))->assertNotFound();
        $this->get(route('my-markets.edit', $roleless))->assertOk();

        $user->removeRole('market_manager');
        $this->get(route('my-markets.edit', $roleless))->assertForbidden();
        $this->assertSame(0, $user->fresh()->managedMarkets()->count());
    }

    public function test_one_market_opens_at_once_and_several_are_listed_and_two_people_can_share_one(): void
    {
        [$a, $b] = Market::orderBy('id')->take(2)->get();
        $one = $this->manager($a);
        $two = $this->manager($a, $b);

        $this->actingAs($one)->get(route('my-markets.index'))->assertRedirect(route('my-markets.edit', $a));
        $this->actingAs($two)->get(route('my-markets.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('markets-manager/index')->has('markets', 2));
        $this->actingAs($one)->put(route('my-markets.update', $a), $this->form($a, ['venue_name' => 'By one']))->assertSessionHasNoErrors();
        $this->actingAs($two)->get(route('my-markets.edit', $a))->assertOk()->assertInertia(fn (Assert $page) => $page->where('values.venue_name', 'By one'));
    }

    public function test_marking_a_market_checked_sets_today_and_saving_does_not(): void
    {
        $market = Market::orderBy('id')->first();
        $market->update(['checked_on' => '2026-08-01']);
        $user = $this->manager($market);

        $this->actingAs($user)->put(route('my-markets.update', $market), $this->form($market))->assertSessionHasNoErrors();
        $this->assertSame('2026-08-01', $market->fresh()->checked_on->toDateString());

        $this->post(route('my-markets.checked', $market))->assertSessionHas('success');
        $this->assertSame('2026-12-15', $market->fresh()->checked_on->toDateString());
        $this->assertSame($user->id, $market->fresh()->updated_by);
    }

    public function test_editors_see_which_markets_were_last_saved_by_a_manager(): void
    {
        [$managed, $other] = Market::orderBy('id')->take(2)->get();
        $this->actingAs($this->manager($managed))->put(route('my-markets.update', $managed), $this->form($managed))->assertSessionHasNoErrors();

        $this->actingAs($this->person('editor'))->get('/manage/markets')->assertInertia(function (Assert $page) use ($managed, $other) {
            $rows = collect($page->toArray()['props']['markets']);
            $this->assertTrue($rows->firstWhere('id', $managed->id)['by_manager']);
            $this->assertFalse($rows->firstWhere('id', $other->id)['by_manager']);
        });
    }

    public function test_the_dashboard_and_the_manual_serve_a_manager(): void
    {
        $market = Market::orderBy('id')->first();
        $user = $this->manager($market);

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('markets.0.id', $market->id)->where('markets.0.name', $market->name));
        $this->get(route('my-markets.edit', $market))->assertInertia(fn (Assert $page) => $page->where('screen_help', '/manual#help-market-manager'));
        $this->get('/manual')->assertOk()->assertSee('For market managers');
        $this->actingAs($this->person('editor'))->get('/manual')->assertDontSee('help-market-manager');
        $this->actingAs($this->person('editor'))->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('markets', null));
    }

    public function test_an_administrator_invites_a_market_manager_with_markets_and_the_email_says_so(): void
    {
        Notification::fake();
        [$a, $b] = Market::orderBy('id')->take(2)->get();
        $this->actingAs($this->person('administrator'));

        $this->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => ['market_manager']])->assertSessionHasErrors('market_ids');
        $this->assertDatabaseMissing('users', ['email' => 'pat@example.test']);

        $this->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => ['market_manager', 'editor'], 'market_ids' => [$a->id, $b->id]])
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'pat@example.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['market_manager', 'editor'], $user->getRoleNames()->all());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $user->managedMarkets()->pluck('markets.id')->all());
        Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $mail) use ($user) {
            $text = implode(' ', $mail->toMail($user)->introLines);

            return str_contains($text, 'an editor and a market manager') || str_contains($text, 'a market manager and an editor')
                ? str_contains($text, 'As a market manager you look after the page of the farmers market assigned to you.') : false;
        });
    }

    public function test_a_market_the_manager_role_is_not_ticked_for_is_not_read_from_the_invitation(): void
    {
        Notification::fake();
        $market = Market::first();
        $this->actingAs($this->person('administrator'))
            ->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => ['editor'], 'market_ids' => [$market->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, MarketAssignment::count());
    }

    public function test_the_users_screen_adds_and_ends_markets_and_unticking_the_role_ends_them_all(): void
    {
        [$a, $b] = Market::orderBy('id')->take(2)->get();
        $user = $this->manager($a);
        $this->actingAs($this->person('administrator'));

        $this->get(route('admin.users.edit', $user))->assertInertia(fn (Assert $page) => $page
            ->where('roles', ['editor', 'curator', 'artist', 'market_manager', 'organization_manager'])
            ->where('markets', fn ($markets) => collect($markets)->pluck('market_id')->all() === [$a->id])
            ->where('available_markets', fn ($markets) => ! collect($markets)->pluck('id')->contains($a->id) && collect($markets)->pluck('id')->contains($b->id)));

        $this->post(route('admin.users.markets.store', $user), ['market_id' => $b->id])->assertSessionHas('success');
        $this->assertSame(2, $user->managedMarkets()->count());

        $this->delete(route('admin.users.markets.destroy', [$user, $a]))->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$b->id], $user->managedMarkets()->pluck('markets.id')->all());
        $this->post(route('admin.users.markets.store', $user), ['market_id' => $a->id])->assertSessionHas('success');
        $this->assertSame(1, MarketAssignment::where('user_id', $user->id)->where('market_id', $a->id)->count());
        $this->assertSame(2, $user->managedMarkets()->count());

        $this->put(route('admin.users.update', $user), ['roles' => ['editor']])->assertSessionHasNoErrors();
        $this->assertSame(['editor'], $user->fresh()->getRoleNames()->all());
        $this->assertSame(0, MarketAssignment::where('user_id', $user->id)->active()->count());
        $this->assertSame(2, MarketAssignment::where('user_id', $user->id)->where('status', 'ended')->count());
    }

    public function test_only_administrators_assign_markets_and_only_to_market_managers(): void
    {
        $market = Market::first();
        $manager = $this->manager();
        $editor = $this->person('editor');

        foreach (['editor', 'market_manager'] as $role) {
            $this->actingAs($this->person($role))->post(route('admin.users.markets.store', $manager), ['market_id' => $market->id])->assertForbidden();
        }

        $this->actingAs($this->person('administrator'));
        $this->post(route('admin.users.markets.store', $editor), ['market_id' => $market->id])->assertStatus(422);
        $this->post(route('admin.users.markets.store', $this->person('administrator')), ['market_id' => $market->id])->assertNotFound();
        $this->post(route('admin.users.markets.store', $manager), ['market_id' => 999999])->assertSessionHasErrors('market_id');
        $this->assertSame(0, MarketAssignment::count());
    }

    public function test_removing_the_account_removes_its_assignments_and_the_market_stays(): void
    {
        $market = Market::first();
        $user = $this->manager($market);

        app(AccountRemoval::class)->remove($user);

        $this->assertSame(0, MarketAssignment::count());
        $this->assertNotNull(Market::find($market->id));
    }

    public function test_the_users_list_names_each_persons_markets(): void
    {
        $market = Market::orderBy('id')->first();
        $this->manager($market);
        $this->actingAs($this->person('administrator'))->get(route('admin.users.index'))->assertInertia(function (Assert $page) use ($market) {
            $rows = collect($page->toArray()['props']['users']);
            $this->assertContains([$market->name], $rows->pluck('markets')->map(fn ($m) => collect($m)->all())->all());
        });
    }

    public function test_the_migration_is_safe_to_run_twice_and_can_be_reversed(): void
    {
        $migration = require database_path('migrations/2026_12_15_000002_add_market_manager_role_and_assignments.php');

        $migration->up();
        $this->assertSame(1, Role::where('name', 'market_manager')->count());
        $this->assertSame(1, Permission::where('name', 'market-page.edit')->count());

        $migration->down();
        $this->assertFalse(Schema::hasTable('market_assignments'));
        $this->assertSame(0, Role::where('name', 'market_manager')->count());
        $this->assertSame(0, Permission::where('name', 'market-page.edit')->count());
    }

    public function test_a_manager_sends_a_photo_that_waits_for_an_administrator_and_never_changes_whether_the_market_is_shown(): void
    {
        Storage::fake('public');
        $market = Market::where('is_hidden', false)->firstOrFail();
        $before = $market->only(['review_state', 'is_hidden']);
        $user = $this->manager($market);
        $send = fn (array $extra = []) => $this->actingAs($user)->post(route('my-markets.pictures.store', $market), [
            'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'kind' => 'stalls', 'alt' => 'Stalls', 'creator' => 'Pat', 'confirm' => true, 'no_ai' => true, ...$extra,
        ]);

        $send(['confirm' => false])->assertSessionHasErrors('confirm');
        $send(['no_ai' => false])->assertSessionHasErrors('no_ai');
        $this->assertSame(1, $market->pictures()->count());

        $send()->assertSessionHasNoErrors();
        $picture = $market->pictures()->reorder('id', 'desc')->firstOrFail();
        $this->assertSame('not_checked', $picture->rights_status);
        $this->assertSame('owner_permission', $picture->rights_basis);
        $this->assertFalse($picture->isShown());
        $this->assertSame($user->id, $picture->rights_given_by);
        $this->assertSame(PictureRights::MARKET_MANAGER_WORDING, $picture->rights_given_text);
        $this->assertNotNull($picture->rights_given_at);
        $this->assertTrue(ImageDeclaration::exists('place_picture', $picture->id));
        // The manager's own screen shows a copy that was made.
        $this->actingAs($user)->get(route('my-markets.edit', $market))->assertInertia(function (Assert $page) use ($picture) {
            $url = collect($page->toArray()['props']['manager']['pictures'])->firstWhere('id', $picture->id)['url'];
            Storage::disk('public')->assertExists(str_replace('/storage/', '', $url));
        });
        $this->assertSame($before, $market->fresh()->only(['review_state', 'is_hidden']));
    }

    public function test_a_manager_cannot_send_a_photo_to_a_market_they_do_not_manage(): void
    {
        $mine = Market::where('is_hidden', false)->firstOrFail();
        $other = Market::where('id', '!=', $mine->id)->firstOrFail();

        $this->actingAs($this->manager($mine))->post(route('my-markets.pictures.store', $other), [
            'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'kind' => 'market', 'alt' => 'x', 'creator' => 'Pat', 'confirm' => true, 'no_ai' => true,
        ])->assertNotFound();
    }
}
