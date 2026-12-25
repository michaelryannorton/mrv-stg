<?php

namespace Tests\Feature\Collections;

use App\Models\Artist;
use App\Models\ArtShow;
use App\Models\Artwork;
use App\Models\DataExportLog;
use App\Models\Listing;
use App\Models\Market;
use App\Models\MarketAssignment;
use App\Models\Media;
use App\Models\RecordRevision;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Collections;
use App\Support\Markets\MarketForm;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;

/** Phase 2 of the review workflow: Museums, Farmers Markets and Public Art follow the same rules as the four research collections. */
class MuseumsMarketsAndArtReviewTest extends CollectionTestCase
{
    private const NOTE = 'SENTINEL-PRIVATE-NOTE-4417';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    /** A picture that is ticked for the page and cleared, so a record that is otherwise ready may be made Public. */
    private function withPicture(Listing|Artwork $record): Listing|Artwork
    {
        $rights = ['approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license', 'license' => 'CC BY 4.0', 'rights_source' => 'import'];
        if ($record instanceof Listing) {
            $media = Media::create(['key' => 'k'.$record->id, 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1]);
            $record->pictures()->create($rights + ['media_id' => $media->id, 'kind' => 'venue', 'alt' => 'a', 'creator' => 'x', 'is_main' => true]);
        } else {
            $record->pictures()->create($rights + ['url' => 'https://example.org/a.jpg', 'credit' => 'x']);
        }

        return $record;
    }

    private function museum(array $extra = []): Listing
    {
        $bare = Arr::pull($extra, 'pictureless', false);
        $record = $this->museumRow($extra);

        return $bare ? $record : $this->withPicture($record);
    }

    private function museumRow(array $extra = []): Listing
    {
        return Listing::create([
            'collection' => Listing::MUSEUMS, 'slug' => 'ready-museum', 'source_id' => 'M0001', 'name' => 'Ready Museum', 'community' => 'Barstow',
            'street_address' => '1 Main St', 'visit_mode' => 'walk_in', 'summary' => 'A railroad museum.', 'needs_check' => false, 'checked_on' => '2026-12-01',
            'sources' => [['label' => 'Museum site', 'url' => 'https://example.org/visit']], 'internal_notes' => self::NOTE, ...$extra,
        ]);
    }

    private function market(array $extra = []): Market
    {
        $bare = Arr::pull($extra, 'pictureless', false);
        $market = Market::create([
            'slug' => 'ready-market', 'name' => 'Ready Market', 'city' => 'Hesperia', 'region' => 'Victor Valley', 'address' => '1 Main St',
            'description' => 'A weekly market.', 'seasons' => [['kind' => 'all_year', 'days' => [['day' => 'Saturday', 'opens' => '09:00', 'closes' => '13:00']]]],
            'needs_check' => false, 'checked_on' => '2026-12-01', 'website' => 'https://example.org/market', 'internal_notes' => self::NOTE, ...$extra,
        ]);
        if (! $bare) {
            $this->shownPicture($market);
        }

        return $market;
    }

    private function artwork(array $extra = []): Artwork
    {
        $bare = Arr::pull($extra, 'pictureless', false);
        $record = $this->artworkRow($extra);

        return $bare ? $record : $this->withPicture($record);
    }

    private function artworkRow(array $extra = []): Artwork
    {
        return Artwork::create([
            'code' => 'T'.fake()->unique()->numberBetween(1, 99999), 'title' => 'Ready Mural', 'type' => 'Mural', 'town' => 'Barstow', 'address' => '1 Main St',
            'description' => 'A mural of a train.', 'sources' => [['title' => 'City', 'url' => 'https://example.org/a']], 'checked_on' => '2026-12-01',
            'internal_notes' => self::NOTE, ...$extra,
        ]);
    }

    public function test_the_three_collections_are_registered_with_their_permissions_and_roles(): void
    {
        $this->assertSame(['museums', 'markets', 'public-art'], array_values(array_intersect(Collections::keys(), ['museums', 'markets', 'public-art'])));
        foreach (['museums', 'markets', 'public-art'] as $key) {
            $this->assertTrue(CollectionAccess::canEdit($this->person('editor'), $key));
            $this->assertFalse(CollectionAccess::canPublish($this->person('editor'), $key));
            $this->assertTrue(CollectionAccess::canPublish($this->person('administrator'), $key));
            $this->assertTrue(CollectionAccess::canEdit($this->collectionEditor([$key]), $key));
        }
    }

    public function test_a_member_given_one_of_the_three_reaches_that_one_and_not_the_others(): void
    {
        $l = $this->museum();
        $m = $this->market();
        $a = $this->artwork();
        $museumsOnly = $this->collectionEditor(['museums']);
        $marketsOnly = $this->collectionEditor(['markets']);
        $artOnly = $this->collectionEditor(['public-art']);

        $this->actingAs($museumsOnly)->get('/manage/museums')->assertOk();
        $this->actingAs($museumsOnly)->get("/manage/museums/{$l->id}")->assertOk();
        $this->actingAs($museumsOnly)->get('/manage/markets')->assertForbidden();
        $this->actingAs($museumsOnly)->get('/manage/arts/artworks')->assertForbidden();
        $this->actingAs($museumsOnly)->get('/manage/outdoors')->assertForbidden();

        $this->actingAs($marketsOnly)->get('/manage/markets')->assertOk();
        $this->actingAs($marketsOnly)->get("/manage/markets/{$m->id}")->assertOk();
        $this->actingAs($marketsOnly)->get('/manage/museums')->assertForbidden();
        $this->actingAs($marketsOnly)->post('/manage/museums/bulk', ['action' => 'checked', 'ids' => [$l->id]])->assertForbidden();

        $this->actingAs($artOnly)->get('/manage/arts/artworks')->assertOk();
        $this->actingAs($artOnly)->get(route('arts.artworks.edit', $a))->assertOk();
        // The artists, shows and what artists send stay with people who manage art.
        $this->actingAs($artOnly)->get('/manage/arts/artists')->assertForbidden();
        $this->actingAs($artOnly)->get('/manage/arts/shows')->assertForbidden();
        $this->actingAs($artOnly)->get('/manage/arts/changes')->assertForbidden();
        $this->actingAs($artOnly)->get('/manage/markets')->assertForbidden();
        // Pictures on an artwork can be added by a person who edits the artworks.
        $this->actingAs($artOnly)->post(route('arts.pictures.store'), [])->assertSessionHasErrors();

        $this->actingAs($artOnly)->get('/manage/arts/artworks')->assertInertia(fn (Assert $page) => $page->where('review.key', 'public-art')->where('review.canPublish', false)->where('review.canExport', false));
    }

    public function test_the_museums_scope_never_reaches_a_record_of_another_collection(): void
    {
        $this->museum();
        Listing::create(['collection' => 'cafes', 'slug' => 'other', 'source_id' => 'X1', 'name' => 'Not a museum', 'community' => 'Barstow']);

        $this->assertSame(1, Collections::get('museums')->query()->count());
        $this->assertSame(2, Listing::count());

        $other = Listing::where('collection', 'cafes')->first();
        $this->actingAs($this->person('administrator'))->get("/manage/museums/{$other->id}")->assertNotFound();
        $this->actingAs($this->person('administrator'))->post("/manage/museums/{$other->id}/review", ['action' => 'take'])->assertNotFound();
        $this->actingAs($this->person('administrator'))->post('/manage/museums/bulk', ['action' => 'checked', 'ids' => [$other->id]]);
        $this->assertNull($other->fresh()->checked_on);
    }

    public function test_a_museum_market_and_artwork_each_need_their_own_things_before_they_can_be_marked_complete(): void
    {
        $editor = $this->person('editor');
        $this->actingAs($editor);

        $bareMuseum = $this->museum(['summary' => '', 'needs_check' => true, 'checked_on' => null, 'sources' => [], 'slug' => 'bare', 'source_id' => 'M2', 'pictureless' => true]);
        $bareMarket = $this->market(['description' => '', 'seasons' => [], 'needs_check' => true, 'checked_on' => null, 'website' => '', 'slug' => 'bare', 'pictureless' => true]);
        $bareArtwork = $this->artwork(['description' => '', 'address' => '', 'sources' => [], 'checked_on' => null, 'pictureless' => true]);

        foreach ([['museums', $bareMuseum, 4], ['markets', $bareMarket, 5], ['public-art', $bareArtwork, 5]] as [$key, $record, $count]) {
            $this->assertCount($count, Collections::get($key)->unmet($record), $key);
            $this->post(route($this->reviewRoute($key), $record->getKey()), ['action' => 'complete'])->assertSessionHas('error');
            $this->assertSame('in_progress', $record->fresh()->review_state, $key);
        }

        foreach ([['museums', $this->museum(['slug' => 'ok', 'source_id' => 'M3'])], ['markets', $this->market(['slug' => 'ok'])], ['public-art', $this->artwork()]] as [$key, $record]) {
            $this->assertSame([], Collections::get($key)->unmet($record), $key);
            $this->post(route($this->reviewRoute($key), $record->getKey()), ['action' => 'complete'])->assertSessionHas('success');
            $record = $record->fresh();
            $this->assertSame('complete', $record->review_state, $key);
            $this->assertTrue($record->is_hidden, $key);
        }
    }

    private function reviewRoute(string $key): string
    {
        return ['museums' => 'museums.manage.review', 'markets' => 'markets.manage.review', 'public-art' => 'arts.artworks.review'][$key];
    }

    public function test_only_an_administrator_makes_them_public_and_a_public_record_shows_no_private_note(): void
    {
        $l = $this->museum();
        $m = $this->market();
        $a = $this->artwork();
        $editor = $this->person('editor');
        $admin = $this->person('administrator');

        foreach ([['museums', $l], ['markets', $m], ['public-art', $a]] as [$key, $record]) {
            $this->actingAs($editor)->post(route($this->reviewRoute($key), $record->getKey()), ['action' => 'complete'])->assertSessionHas('success');
            $this->actingAs($editor)->post(route($this->reviewRoute($key), $record->getKey()), ['action' => 'publish'])->assertSessionHas('error');
            $this->assertSame('complete', $record->fresh()->review_state, $key);
        }
        $this->get('/museums/ready-museum')->assertNotFound();
        $this->get('/public-art/'.$a->code)->assertNotFound();
        $this->assertSame([], $this->get('/farmers-markets')->inertiaProps('markets'));

        foreach ([['museums', $l], ['markets', $m], ['public-art', $a]] as [$key, $record]) {
            $this->actingAs($admin)->post(route($this->reviewRoute($key), $record->getKey()), ['action' => 'publish'])->assertSessionHas('success');
            $this->assertSame('public', $record->fresh()->review_state, $key);
            $this->assertFalse($record->fresh()->is_hidden, $key);
        }

        foreach (['/museums/ready-museum', '/public-art/'.$a->code, '/farmers-markets', '/museums', '/public-art'] as $address) {
            $response = $this->get($address)->assertOk();
            $this->assertStringNotContainsString(self::NOTE, (string) $response->getContent(), $address);
        }
    }

    public function test_a_record_added_on_the_site_starts_in_progress_and_off_the_page(): void
    {
        $editor = $this->person('editor');
        $this->actingAs($editor);

        $this->post('/manage/arts/artworks', ['title' => 'New mural', 'type' => 'Mural', 'town' => 'Barstow', 'status' => 'current', 'internal_notes' => 'private words'])
            ->assertSessionHasNoErrors();
        $work = Artwork::where('title', 'New mural')->firstOrFail();
        $this->assertSame('in_progress', $work->review_state);
        $this->assertTrue($work->is_hidden);
        $this->assertSame('private words', $work->internal_notes);
        $this->assertSame($editor->id, $work->updated_by);
        $this->assertSame('created', RecordRevision::where(['collection' => 'public-art', 'record_id' => $work->id])->value('action'));
    }

    public function test_only_an_administrator_can_withhold_an_artwork_and_withholding_is_separate_from_being_public(): void
    {
        $work = $this->artwork(['review_state' => 'public']);
        $payload = ['title' => 'Ready Mural', 'type' => 'Mural', 'town' => 'Barstow', 'status' => 'current', 'is_withheld' => true];

        $this->actingAs($this->person('editor'))->put(route('arts.artworks.update', $work), $payload)->assertSessionHasNoErrors();
        $this->assertFalse($work->fresh()->is_withheld);
        $this->assertSame('public', $work->fresh()->review_state);

        $this->actingAs($this->person('administrator'))->put(route('arts.artworks.update', $work), $payload)->assertSessionHasNoErrors();
        $this->assertTrue($work->fresh()->is_withheld);
        $this->assertSame('public', $work->fresh()->review_state);
    }

    public function test_an_editors_save_to_a_public_record_keeps_it_public_and_shows_under_changed_since_public(): void
    {
        $l = $this->museum(['review_state' => 'public']);
        $editor = $this->person('editor');

        $this->actingAs($editor)->put("/manage/museums/{$l->id}", ['name' => 'Ready Museum', 'community' => 'Barstow', 'visit_mode' => 'walk_in', 'admission_kind' => 'unknown', 'summary' => 'A changed summary.', 'version' => $l->updated_at->toIso8601String()]);
        $this->assertSame('public', $l->fresh()->review_state);
        $this->assertSame('A changed summary.', $l->fresh()->summary);
        $this->assertSame(1, RecordRevision::where(['collection' => 'museums', 'record_id' => $l->id, 'action' => 'updated'])->count());
        $this->actingAs($this->person('administrator'))->get('/manage/museums?attention=changed')->assertInertia(fn (Assert $page) => $page->has('museums', 1));
    }

    public function test_a_market_managers_save_stays_live_writes_a_history_line_and_shows_no_review_controls(): void
    {
        $m = $this->market(['review_state' => 'public']);
        $manager = $this->person('market_manager');
        MarketAssignment::create(['market_id' => $m->id, 'user_id' => $manager->id, 'status' => 'active', 'assigned_by_user_id' => $this->person('administrator')->id]);

        $this->actingAs($manager)->get(route('my-markets.edit', $m))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('review')->missing('history')->missing('market.state'));
        $this->actingAs($manager)->get('/manage/markets')->assertForbidden();

        $values = MarketForm::values($m);
        $this->actingAs($manager)->put(route('my-markets.update', $m), [...$values, 'why_visit' => 'Fresh peaches.'])->assertSessionHasNoErrors();

        $this->assertSame('public', $m->fresh()->review_state);
        $this->assertSame('Fresh peaches.', $m->fresh()->why_visit);
        $this->assertSame($manager->id, RecordRevision::where(['collection' => 'markets', 'record_id' => $m->id])->latest('id')->value('user_id'));
        $this->assertSame(self::NOTE, $m->fresh()->internal_notes);

        $this->actingAs($this->person('administrator'))->get('/manage/markets?attention=changed')->assertInertia(fn (Assert $page) => $page->has('markets', 1));
    }

    public function test_the_three_lists_page_filter_and_count(): void
    {
        for ($i = 1; $i <= 42; $i++) {
            $this->artwork(['title' => "Mural {$i}", 'review_state' => $i % 2 === 0 ? 'public' : 'in_progress']);
        }
        $admin = $this->person('administrator');

        $this->actingAs($admin)->get('/manage/arts/artworks')->assertInertia(fn (Assert $page) => $page->has('artworks', 40)->where('page.total', 42)->where('counts.shown', 21)->where('counts.all', 42));
        $this->actingAs($admin)->get('/manage/arts/artworks?status=shown&town=Barstow')->assertInertia(fn (Assert $page) => $page->has('artworks', 21));
        $this->actingAs($admin)->get('/manage/arts/artworks?attention=no_source')->assertInertia(fn (Assert $page) => $page->has('artworks', 0));
    }

    public function test_artists_and_shows_have_private_notes_that_artists_and_visitors_never_get(): void
    {
        $admin = $this->person('administrator');
        $editor = $this->person('editor');
        $artistUser = $this->person('artist');
        $artist = Artist::create(['code' => 'A9001', 'name' => 'Pat Painter', 'bio' => 'Paints walls.', 'internal_notes' => self::NOTE]);
        $artist->forceFill(['user_id' => $artistUser->id])->save();
        $show = ArtShow::create(['title' => 'Walls', 'venue' => 'Hall', 'status' => ArtShow::PUBLISHED, 'internal_notes' => self::NOTE]);
        $show->artists()->sync([$artist->id]);

        foreach ([$admin, $editor] as $staff) {
            $this->actingAs($staff)->get(route('arts.artists.edit', $artist))->assertInertia(fn (Assert $page) => $page
                ->where('artist.internal_notes', self::NOTE)->where('notes.text', fn ($text) => str_contains($text, 'people who manage art') && str_contains($text, 'the artist')));
            $this->actingAs($staff)->get(route('arts.shows.edit', $show))->assertInertia(fn (Assert $page) => $page->where('show.internal_notes', self::NOTE)->has('notes.names'));
        }

        foreach (['arts.artists.create', 'arts.shows.create'] as $name) {
            $this->actingAs($editor)->get(route($name))->assertInertia(fn (Assert $page) => $page->has('notes.text')->has('notes.names'));
        }

        $this->actingAs($editor)->put(route('arts.artists.update', $artist), ['name' => 'Pat Painter', 'internal_notes' => '  Call the gallery first.  '])->assertSessionHasNoErrors();
        $this->assertSame('Call the gallery first.', $artist->fresh()->internal_notes);
        $this->put(route('arts.shows.update', $show), ['title' => 'Walls', 'venue' => 'Hall', 'internal_notes' => 'Venue wants a loan form.', 'artist_ids' => [$artist->id]])->assertSessionHasNoErrors();
        $this->assertSame('Venue wants a loan form.', $show->fresh()->internal_notes);
        $this->put(route('arts.shows.update', $show), ['title' => 'Walls', 'venue' => 'Hall', 'internal_notes' => '', 'artist_ids' => [$artist->id]]);
        $this->assertNull($show->fresh()->internal_notes);
        $this->post(route('arts.shows.store'), ['title' => 'New', 'venue' => 'Barn', 'internal_notes' => 'Ask about dates.', 'artist_ids' => [$artist->id]])->assertSessionHasNoErrors();
        $this->assertSame('Ask about dates.', ArtShow::where('title', 'New')->first()->internal_notes);

        // The artist's own page, a change they send and a show they send neither carry nor change the notes.
        Artist::whereKey($artist->id)->update(['internal_notes' => self::NOTE]);
        $this->actingAs($artistUser)->get(route('artist-page.edit'))->assertOk()->assertDontSee(self::NOTE, false);
        $this->put(route('artist-page.update'), ['name' => 'Pat Painter', 'bio' => 'New bio', 'internal_notes' => 'I wrote this.'])->assertSessionHasNoErrors();
        $this->post(route('artist-page.shows.store'), ['title' => 'Mine', 'venue' => 'Cafe', 'internal_notes' => 'I wrote this too.'])->assertSessionHasNoErrors();
        $this->assertSame(self::NOTE, $artist->fresh()->internal_notes);
        $this->assertNull(ArtShow::where('title', 'Mine')->first()?->internal_notes);
        $this->actingAs($artistUser)->get(route('arts.artists.edit', $artist))->assertForbidden();

        // No public page, list or data sent to a visitor holds them.
        auth()->logout();
        foreach (['/public-art', '/public-art/'.Artwork::query()->value('code'), '/local-arts'] as $address) {
            $this->get($address)->assertDontSee(self::NOTE, false);
        }
    }

    public function test_every_list_row_carries_what_the_page_reads(): void
    {
        $this->museum();
        $this->market();
        $this->artwork(['description' => '', 'sources' => [], 'pictureless' => true]);
        $admin = $this->person('administrator');
        $review = ['state', 'stateLabel', 'assignee', 'assigneeId', 'checkedBy', 'attention', 'hidden', 'checked'];

        foreach ([['/manage/museums', 'museums'], ['/manage/markets', 'markets'], ['/manage/arts/artworks', 'artworks']] as [$address, $prop]) {
            $this->actingAs($admin)->get($address)->assertInertia(function (Assert $page) use ($prop, $review) {
                foreach ($review as $key) {
                    $page->has("{$prop}.0.{$key}");
                }
                $page->has('page.total')->has('choices.attention')->has('statuses')->has('counts.all')->has('review.attentionOptions');
            });
        }
        $this->actingAs($admin)->get('/manage/arts/artworks')->assertInertia(fn (Assert $page) => $page->where('artworks.0.attention', ['No description', 'No source page', 'No picture']));
    }

    public function test_the_downloads_exist_for_the_three_and_only_for_administrators_and_are_logged(): void
    {
        $this->museum();
        $this->market();
        $this->artwork();

        foreach (['museums', 'markets', 'public-art'] as $key) {
            $this->actingAs($this->person('editor'))->get("/manage/{$key}/export")->assertForbidden();
            $this->actingAs($this->collectionEditor([$key]))->get("/manage/{$key}/export")->assertForbidden();
        }
        $admin = $this->person('administrator');
        $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get('/manage/museums/export?whole=1&format=json')->assertOk();
        $this->assertStringContainsString(self::NOTE, $response->streamedContent());
        $this->assertSame(1, DataExportLog::where(['collection' => 'museums', 'user_id' => $admin->id, 'rows' => 1])->count());
    }

    public function test_an_import_starts_every_record_in_progress_and_keeps_what_the_file_said(): void
    {
        $this->artisan('museums:import', ['--no-pictures' => true])->assertSuccessful();
        $total = Listing::count();
        $this->assertGreaterThan(0, $total);
        $this->assertSame(0, Listing::where('is_hidden', false)->count());
        $this->assertSame($total, Listing::where('review_state', 'in_progress')->count());
        $this->assertSame($total, Listing::where('research_shown', true)->count());
        $this->assertNotNull(Listing::first()->import_snapshot);
    }
}
