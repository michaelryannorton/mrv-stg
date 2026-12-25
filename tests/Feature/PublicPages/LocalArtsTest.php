<?php

namespace Tests\Feature\PublicPages;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Models\User;
use App\Support\ArtDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/**
 * The public Local Arts pages: the import of the data files, the four addresses, and the rules about what is sent:
 * never a hidden record or a picture waiting for review; a picture that is not approved, or a withheld record, only
 * while the site is private.
 */
class LocalArtsTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('art:import', ['--apply' => true, '--confirm-no-ai' => true])->assertOk();
        $this->publishImported(Artwork::class);
    }

    /** @return list<array<string, mixed>> */
    private function data(string $name): array
    {
        return json_decode(file_get_contents(resource_path("data/public-art/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    private function aWorkWithAnUnapprovedPicture(): Artwork
    {
        return ArtPicture::where('approved', false)->whereNotNull('artwork_id')->firstOrFail()->artwork;
    }

    public function test_the_import_loads_everything_in_the_files_with_the_links_between_them(): void
    {
        $works = $this->data('artworks');
        $artists = $this->data('artists');

        $this->assertSame(count($works), Artwork::count());
        $this->assertSame(count($artists), Artist::count());
        $this->assertSame(array_sum(array_map(fn (array $w) => count($w['pictures']), $works)), ArtPicture::count());

        foreach ($artists as $artist) {
            $this->assertEqualsCanonicalizing(
                $artist['works'],
                Artist::where('code', $artist['code'])->firstOrFail()->artworks->pluck('code')->all(),
                "{$artist['code']} has other works in the database than in the file.",
            );
        }
        foreach (Artwork::pluck('status')->unique() as $status) {
            $this->assertArrayHasKey($status, Artwork::STATUSES);
        }
        foreach (Artwork::pluck('type')->unique() as $type) {
            $this->assertContains($type, Artwork::TYPES);
        }
    }

    public function test_a_second_import_adds_nothing_and_changes_nothing_already_edited(): void
    {
        $work = Artwork::orderBy('id')->firstOrFail();
        $work->update(['title' => 'Edited in the dashboard']);
        $counts = [Artwork::count(), Artist::count(), ArtPicture::count()];

        $this->artisan('art:import', ['--apply' => true, '--confirm-no-ai' => true])->expectsOutput('Added 0 artists, 0 artworks and 0 pictures.')->assertOk();

        $this->assertSame($counts, [Artwork::count(), Artist::count(), ArtPicture::count()]);
        $this->assertSame('Edited in the dashboard', $work->fresh()->title);
    }

    public function test_the_import_writes_nothing_without_apply(): void
    {
        Artwork::query()->delete();

        $this->artisan('art:import')->expectsOutputToContain('Nothing was written.')->assertOk();

        $this->assertSame(0, Artwork::count());
    }

    public function test_the_four_pages_render_for_a_signed_in_user_while_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);
        $this->actingAs(User::factory()->create()->assignRole('organization_manager'));

        $works = $this->data('artworks');
        $artists = $this->data('artists');

        $this->get('/public-art')->assertOk()->assertInertia(fn (Assert $page) => $page->component('art/index')->has('artworks', count($works)));
        $this->get('/public-art/'.$works[0]['code'])->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('art/show')->where('artwork.code', $works[0]['code'])->has('makers')->has('sameArtist')->has('nearby'),
        );
        $this->get('/local-artists')->assertOk()->assertInertia(fn (Assert $page) => $page->component('artists/index')->has('artists', count($artists)));
        $this->get('/local-artists/'.$artists[0]['code'])->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('artists/show')->where('artist.code', $artists[0]['code'])->has('works', count($artists[0]['works'])),
        );
    }

    public function test_the_detail_pages_are_closed_to_a_signed_out_visitor_while_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);

        foreach (['/public-art/'.Artwork::value('code'), '/local-artists', '/local-artists/'.Artist::value('code')] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_an_unknown_code_is_not_found(): void
    {
        config(['app.invite_only' => false]);

        $this->get('/public-art/NOPE-1')->assertNotFound();
        $this->get('/local-artists/NOPE-1')->assertNotFound();
        $this->get('/public-art/a%3Cb')->assertNotFound();
    }

    public function test_unapproved_pictures_are_sent_only_while_the_site_is_private(): void
    {
        $code = $this->aWorkWithAnUnapprovedPicture()->code;

        config(['app.invite_only' => true]);
        $this->assertNotSame([], (new ArtDirectory)->artwork($code)['artwork']['pictures']);

        config(['app.invite_only' => false]);
        $public = new ArtDirectory;
        $this->assertFalse($public->isPrivate());
        foreach ($public->artworkCards() as $card) {
            $this->assertTrue($card['picture'] === null || $card['picture']['approved'], "{$card['code']} sends an unapproved picture.");
        }

        // The work has no picture that may be shown, so once the site is open it has no page.
        $this->get('/public-art/'.$code)->assertNotFound();
    }

    public function test_a_picture_waiting_for_review_is_never_sent(): void
    {
        $artist = Artist::orderBy('id')->firstOrFail();
        $artist->pictures()->create(['url' => 'https://example.test/new.jpg', 'credit' => 'The artist', 'approved' => true, 'in_review' => true]);

        config(['app.invite_only' => true]);
        $sent = (new ArtDirectory)->artist($artist->code)['artist'];

        $this->assertSame([], $sent['pictures']);
        $this->assertNull($sent['picture']);
    }

    public function test_a_withheld_record_disappears_only_when_the_site_is_public(): void
    {
        $artist = Artist::has('artworks')->orderBy('id')->firstOrFail();
        $work = $artist->artworks()->firstOrFail();
        $artist->update(['is_withheld' => true]);
        $work->update(['is_withheld' => true]);

        config(['app.invite_only' => true]);
        $this->assertNotNull((new ArtDirectory)->artist($artist->code));
        $this->assertNotNull((new ArtDirectory)->artwork($work->code));

        config(['app.invite_only' => false]);
        $public = new ArtDirectory;
        $this->assertNull($public->artist($artist->code));
        $this->assertNull($public->artwork($work->code));
        $this->assertNotContains($artist->code, array_column($public->artistCards(), 'code'));
        $this->assertNotContains($work->code, array_column($public->artworkCards(), 'code'));
    }

    public function test_a_hidden_record_is_gone_even_while_the_site_is_private(): void
    {
        $artist = Artist::has('artworks')->orderBy('id')->firstOrFail();
        $work = $artist->artworks()->firstOrFail();
        $work->update(['is_hidden' => true]);

        config(['app.invite_only' => true]);
        $this->actingAs(User::factory()->create()->assignRole('organization_manager'));

        $this->get('/public-art/'.$work->code)->assertNotFound();
        $this->assertNotContains($work->code, array_column((new ArtDirectory)->artist($artist->code)['works'], 'code'));
    }
}
