<?php

namespace Tests\Feature\Collections;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Models\DataExportLog;
use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\Media;
use App\Models\RecordRevision;
use App\Support\ArtDirectory;
use App\Support\Pictures\PictureRights;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** Per-image rights (logs/2026 1224 1338 Plan For Per Image Rights Tracking And A Picture Requirement Before Make Public.md). */
class PictureRightsTest extends CollectionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    private function work(array $extra = []): Artwork
    {
        return Artwork::create([
            'code' => 'R'.fake()->unique()->numberBetween(1, 99999), 'title' => 'Rights Mural', 'type' => 'Mural', 'town' => 'Barstow', 'address' => '1 Main St',
            'description' => 'A mural.', 'sources' => [['title' => 'City', 'url' => 'https://example.org/a']], 'checked_on' => '2026-12-01', ...$extra,
        ]);
    }

    private function museum(): Listing
    {
        return Listing::create([
            'collection' => Listing::MUSEUMS, 'slug' => 'rights-museum', 'source_id' => 'M9', 'name' => 'Rights Museum', 'community' => 'Barstow',
            'summary' => 'A museum.', 'needs_check' => false, 'checked_on' => '2026-12-01', 'sources' => [['label' => 'Site', 'url' => 'https://example.org']],
        ]);
    }

    private function museumPicture(Listing $l, array $extra = []): ListingPicture
    {
        $media = Media::create(['key' => 'k'.fake()->unique()->numberBetween(1, 99999), 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1]);

        return $l->pictures()->create(['media_id' => $media->id, 'kind' => 'venue', 'alt' => 'a', 'creator' => 'Pat', 'license' => 'CC BY 4.0', 'source_url' => 'https://commons.example/a', 'approved' => true, ...$extra]);
    }

    private function artPicture(Artwork $w, array $extra = []): ArtPicture
    {
        return $w->pictures()->create(['url' => 'https://example.org/a.jpg', 'credit' => 'Pat', 'license' => 'CC BY 4.0', 'link' => 'https://example.org/page', 'approved' => true, ...$extra]);
    }

    public function test_the_license_list_gives_a_basis_and_the_restrictions(): void
    {
        $this->assertSame(['basis' => 'public_domain', 'restriction' => ''], PictureRights::fromLicense('No known restrictions (public domain collection)'));
        $this->assertSame(['basis' => 'public_domain', 'restriction' => ''], PictureRights::fromLicense('Public Domain Mark'));
        $this->assertSame(['basis' => 'cc0', 'restriction' => ''], PictureRights::fromLicense('CC0'));
        $this->assertSame(['basis' => 'open_license', 'restriction' => ''], PictureRights::fromLicense('CC BY 4.0'));
        $this->assertSame(['basis' => 'open_license', 'restriction' => 'sharealike'], PictureRights::fromLicense('CC BY-SA 2.0'));
        $this->assertSame(['basis' => 'open_license', 'restriction' => 'noncommercial,sharealike'], PictureRights::fromLicense('CC BY-NC-SA 4.0'));
        $this->assertSame(['basis' => 'artist_permission', 'restriction' => ''], PictureRights::fromLicense('Shared by the artist'));
        $this->assertNull(PictureRights::fromLicense('Used with permission'));
        $this->assertNull(PictureRights::fromLicense(''));

        // At import a picture the file approved is cleared only when its license is on the list.
        $this->assertSame('cleared', PictureRights::forImport('CC BY 4.0', true)['rights_status']);
        $this->assertSame('not_checked', PictureRights::forImport('Used with permission', true)['rights_status']);
        $this->assertSame('not_checked', PictureRights::forImport('CC BY 4.0', false)['rights_status']);
        $this->assertSame('import', PictureRights::forImport('CC0', true)['rights_source']);
    }

    public function test_a_picture_is_shown_only_when_ticked_cleared_and_not_past_its_end_date(): void
    {
        $w = $this->work();
        $ticked = $this->artPicture($w, ['rights_status' => 'not_checked']);
        $this->assertFalse($ticked->isShown());
        $ticked->update(['rights_status' => 'cleared', 'rights_basis' => 'open_license']);
        $this->assertTrue($ticked->fresh()->isShown());
        $ticked->update(['rights_expires_on' => now('America/Los_Angeles')->subDay()->toDateString()]);
        $this->assertFalse($ticked->fresh()->isShown());
        $ticked->update(['rights_expires_on' => now('America/Los_Angeles')->addDay()->toDateString()]);
        $this->assertTrue($ticked->fresh()->isShown());
        $ticked->update(['approved' => false]);
        $this->assertFalse($ticked->fresh()->isShown());
        $this->assertSame(0, ArtPicture::shown()->count());
    }

    public function test_an_uncleared_picture_is_not_sent_to_a_visitor_once_the_site_is_open(): void
    {
        $w = $this->work(['review_state' => 'public', 'is_hidden' => false]);
        $this->artPicture($w, ['rights_status' => 'not_checked']);
        // With no picture it may show, the record is not listed at all once the site is open.
        $this->assertNull(app(ArtDirectory::class)->artwork($w->code));

        $w->pictures()->update(['rights_status' => 'cleared', 'rights_basis' => 'open_license']);
        app()->forgetInstance(ArtDirectory::class);
        $this->assertCount(1, app(ArtDirectory::class)->artwork($w->code)['artwork']['pictures']);
    }

    public function test_an_editor_clears_an_open_license_picture_with_what_it_needs_and_a_history_line_is_written(): void
    {
        $w = $this->work();
        $picture = $this->artPicture($w);
        $editor = $this->person('editor');
        $this->actingAs($editor);

        $this->put(route('arts.pictures.update', $picture), ['credit' => 'Pat', 'link' => '', 'license' => 'CC BY 4.0', 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license'])
            ->assertSessionHasErrors('rights_status');
        $this->assertSame('not_checked', $picture->fresh()->rights_status);

        $this->put(route('arts.pictures.update', $picture), ['credit' => 'Pat', 'link' => 'https://example.org/page', 'license' => 'CC BY 4.0', 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license'])
            ->assertSessionHasNoErrors();
        $fresh = $picture->fresh();
        $this->assertSame('cleared', $fresh->rights_status);
        $this->assertSame($editor->id, $fresh->rights_checked_by);
        $this->assertSame('person', $fresh->rights_source);
        $this->assertNotNull($fresh->rights_checked_on);
        $this->assertTrue($fresh->isShown());

        $line = RecordRevision::where('collection', 'public-art')->where('record_id', $w->id)->latest('id')->first();
        $this->assertSame('Picture rights', $line->note);
        $this->assertStringContainsString('Cleared', $line->changes["picture {$picture->id} rights"][1]);
    }

    public function test_only_an_administrator_clears_on_a_permission_basis_and_it_needs_the_proof(): void
    {
        $w = $this->work();
        $picture = $this->artPicture($w, ['license' => 'Used with permission']);
        $body = ['credit' => 'Pat', 'link' => '', 'license' => 'Used with permission', 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'owner_permission', 'rights_evidence' => 'Email from J. Smith, 2026-12-10'];

        $this->actingAs($this->person('editor'))->put(route('arts.pictures.update', $picture), $body)->assertSessionHasErrors('rights_basis');
        $this->assertSame('not_checked', $picture->fresh()->rights_status);

        $admin = $this->person('administrator');
        $this->actingAs($admin)->put(route('arts.pictures.update', $picture), [...$body, 'rights_evidence' => ''])->assertSessionHasErrors('rights_evidence');
        $this->put(route('arts.pictures.update', $picture), $body)->assertSessionHasNoErrors();
        $this->assertSame('cleared', $picture->fresh()->rights_status);
        $this->assertSame($admin->id, $picture->fresh()->rights_checked_by);

        // An editor leaves a picture an administrator cleared on that basis as it is, and may still change its caption fields.
        $this->actingAs($this->person('editor'))->put(route('arts.pictures.update', $picture), [...$body, 'rights_status' => 'not_checked'])->assertSessionHasErrors('rights_status');
        $this->assertSame('cleared', $picture->fresh()->rights_status);
        $this->put(route('arts.pictures.update', $picture), [...$body, 'credit' => 'Pat Smith'])->assertSessionHasNoErrors();
        $this->assertSame('Pat Smith', $picture->fresh()->credit);
    }

    public function test_a_museum_picture_is_cleared_in_the_same_way_and_restrictions_follow_the_license(): void
    {
        $l = $this->museum();
        $picture = $this->museumPicture($l);
        $this->actingAs($this->person('editor'));

        $body = ['kind' => 'venue', 'alt' => 'a', 'creator' => 'Pat', 'license' => 'CC BY-NC-SA 4.0', 'source_url' => 'https://commons.example/a', 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license'];
        $this->put(route('museums.manage.pictures.update', $picture), $body)->assertSessionHasNoErrors();
        $fresh = $picture->fresh();
        $this->assertSame('noncommercial,sharealike', $fresh->rights_restriction);
        $this->assertTrue($fresh->isShown());

        $this->put(route('museums.manage.pictures.update', $picture), [...$body, 'rights_status' => 'refused'])->assertSessionHasNoErrors();
        $this->assertFalse($picture->fresh()->isShown());
    }

    public function test_a_new_picture_can_be_added_cleared_or_not(): void
    {
        Storage::fake('public');
        $l = $this->museum();
        $this->actingAs($this->person('editor'));
        $file = UploadedFile::fake()->image('a.jpg', 600, 400);

        $this->post(route('museums.manage.pictures.store', $l), [
            'picture' => $file, 'no_ai' => true, 'kind' => 'venue', 'alt' => 'A', 'creator' => 'Pat', 'license' => 'CC0', 'source_url' => 'https://commons.example/a', 'approved' => true,
            'rights_status' => 'cleared', 'rights_basis' => 'cc0',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($l->pictures()->first()->isShown());
    }

    public function test_a_museum_or_artwork_needs_a_shown_picture_to_be_marked_complete_and_to_be_made_public(): void
    {
        $l = $this->museum();
        $w = $this->work();
        $editor = $this->person('editor');
        $admin = $this->person('administrator');

        $this->actingAs($editor)->post(route('museums.manage.review', $l->id), ['action' => 'complete'])->assertSessionHas('error');
        $this->post(route('arts.artworks.review', $w->id), ['action' => 'complete'])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('museums.manage.review', $l->id), ['action' => 'publish'])->assertSessionHas('error');
        $this->post(route('arts.artworks.review', $w->id), ['action' => 'publish'])->assertSessionHas('error');
        $this->assertSame('in_progress', $l->fresh()->review_state);

        $this->museumPicture($l, ['rights_status' => 'not_checked']);
        $this->actingAs($admin)->post(route('museums.manage.review', $l->id), ['action' => 'publish'])->assertSessionHas('error');

        $this->museumPicture($l, ['rights_status' => 'cleared', 'rights_basis' => 'open_license']);
        $this->artPicture($w, ['rights_status' => 'cleared', 'rights_basis' => 'open_license']);
        $this->post(route('museums.manage.review', $l->id), ['action' => 'publish'])->assertSessionHas('success');
        $this->post(route('arts.artworks.review', $w->id), ['action' => 'publish'])->assertSessionHas('success');
        $this->assertSame('public', $l->fresh()->review_state);
    }

    public function test_a_public_record_without_a_shown_picture_is_not_listed_once_the_site_is_open_and_is_while_it_is_private(): void
    {
        $w = $this->work(['review_state' => 'public', 'is_hidden' => false]);
        $with = $this->work(['review_state' => 'public', 'is_hidden' => false, 'title' => 'Has one']);
        $this->artPicture($with, ['rights_status' => 'cleared', 'rights_basis' => 'open_license']);
        $admin = $this->person('administrator');

        $this->assertNull(app(ArtDirectory::class)->artwork($w->code));
        $this->assertNotNull(app(ArtDirectory::class)->artwork($with->code));

        config(['app.invite_only' => true]);
        app()->forgetInstance(ArtDirectory::class);
        $this->assertNotNull(app(ArtDirectory::class)->artwork($w->code));

        // Marking it checked is not a change of its pictures, so it stays as it is; the filter and the rights screen count it.
        $this->actingAs($admin)->post(route('arts.artworks.review', $w->id), ['action' => 'checked'])->assertSessionHas('success');
        $this->assertSame('public', $w->fresh()->review_state);
        $this->get('/manage/arts/artworks?attention=no_picture')->assertInertia(fn (Assert $page) => $page->where('page.total', 1)->where('artworks.0.id', $w->id)->where('counts.all', 2));
        $this->get('/admin/picture-rights?collection=public-art')->assertInertia(fn (Assert $page) => $page->where('counts.records', 2)->where('counts.public_without_picture', 1));
    }

    public function test_the_picture_rights_screen_is_for_administrators_and_confirms_or_withdraws_in_bulk(): void
    {
        $l = $this->museum();
        $atImport = $this->museumPicture($l, ['rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import']);
        $other = $this->museumPicture($l, ['rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import', 'license' => 'CC BY-NC 4.0', 'rights_restriction' => 'noncommercial']);
        $admin = $this->person('administrator');

        $this->actingAs($this->person('editor'))->get('/admin/picture-rights')->assertForbidden();
        $this->post('/admin/picture-rights/bulk', ['collection' => 'museums', 'action' => 'confirm', 'ids' => [$atImport->id]])->assertForbidden();
        $this->get('/admin/picture-rights/export')->assertForbidden();

        $this->actingAs($admin)->get('/admin/picture-rights')->assertOk()->assertInertia(fn (Assert $page) => $page->where('page.total', 2)->where('counts.at_import', 2)->where('counts.restricted', 1)->has('rows.0.rights.status'));
        $this->get('/admin/picture-rights?flag=at_import&restriction=noncommercial')->assertInertia(fn (Assert $page) => $page->where('page.total', 1)->where('rows.0.id', $other->id));

        $this->post('/admin/picture-rights/bulk', ['collection' => 'museums', 'action' => 'confirm', 'ids' => [$atImport->id]])->assertSessionHas('success');
        $fresh = $atImport->fresh();
        $this->assertSame('person', $fresh->rights_source);
        $this->assertSame($admin->id, $fresh->rights_checked_by);

        $this->post('/admin/picture-rights/bulk', ['collection' => 'museums', 'action' => 'withdraw', 'ids' => [$other->id]])->assertSessionHas('success');
        $this->assertSame('not_checked', $other->fresh()->rights_status);
        $this->assertFalse($other->fresh()->isShown());
        $this->assertSame(2, RecordRevision::where('collection', 'museums')->where('record_id', $l->id)->where('note', 'Picture rights')->count());
    }

    public function test_the_export_is_a_logged_download_for_an_administrator(): void
    {
        $l = $this->museum();
        $this->museumPicture($l, ['rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import']);
        $this->withoutMiddleware(RequirePassword::class);

        $response = $this->actingAs($this->person('administrator'))->get('/admin/picture-rights/export?collection=museums');
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('rights_status', $csv);
        $this->assertStringContainsString('cleared at import, nobody named', $csv);
        $this->assertSame(1, DataExportLog::where('collection', 'picture-rights')->count());
    }

    public function test_a_photo_an_artist_sends_carries_their_confirmation_and_waits_for_an_administrator(): void
    {
        Storage::fake('public');
        $user = $this->person('artist');
        $artist = Artist::create(['code' => 'A9100', 'name' => 'Pat Painter']);
        $artist->forceFill(['user_id' => $user->id])->save();

        $this->actingAs($user)->post(route('artist-page.pictures.store'), ['no_ai' => true, 'picture' => UploadedFile::fake()->image('p.jpg', 600, 400), 'credit' => 'Pat', 'mine' => true])->assertSessionHasNoErrors();
        $picture = ArtPicture::firstOrFail();
        $this->assertSame('artist_permission', $picture->rights_basis);
        $this->assertSame('not_checked', $picture->rights_status);
        $this->assertSame($user->id, $picture->rights_given_by);
        $this->assertSame(PictureRights::ARTIST_WORDING, $picture->rights_given_text);
        $this->assertNotNull($picture->rights_given_at);
        $this->assertFalse($picture->isShown());

        $body = ['credit' => 'Pat', 'link' => '', 'license' => 'Shared by the artist', 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'artist_permission', 'rights_evidence' => 'The artist confirmed it when sending'];
        $this->actingAs($this->person('editor'))->put(route('arts.pictures.update', $picture), $body)->assertSessionHasErrors('rights_basis');
        $this->actingAs($this->person('administrator'))->put(route('arts.pictures.update', $picture), $body)->assertSessionHasNoErrors();
        $this->assertTrue($picture->fresh()->isShown());
        $this->assertFalse($picture->fresh()->in_review);
    }

    public function test_the_lists_and_edit_screens_ask_for_a_copy_of_the_picture_that_was_made(): void
    {
        $l = $this->museum();
        $small = $this->museumPicture($l);
        $small->media->update(['widths' => [300]]);
        $usual = $this->museumPicture($l);
        $usual->media->update(['widths' => [480, 960]]);
        $addresses = ['/storage/media/'.$small->media->key.'/300.webp', '/storage/media/'.$usual->media->key.'/480.webp'];
        $this->actingAs($this->person('administrator'));

        foreach (['/admin/picture-rights' => 'rows', route('museums.manage.edit', $l->id) => 'pictures'] as $address => $prop) {
            $this->get($address)->assertInertia(function (Assert $page) use ($prop, $addresses) {
                $this->assertEqualsCanonicalizing($addresses, array_column($page->toArray()['props'][$prop], 'url'));
            });
        }
    }

    public function test_the_edit_screens_send_the_rights_of_each_picture(): void
    {
        $l = $this->museum();
        $this->museumPicture($l, ['rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import']);
        $w = $this->work();
        $this->artPicture($w);
        $this->actingAs($this->person('administrator'));

        $this->get(route('museums.manage.edit', $l->id))->assertInertia(fn (Assert $page) => $page->where('pictures.0.rights.status', 'cleared')->where('pictures.0.rights.source', 'import')->where('pictures.0.rights.shown', true));
        $this->get(route('arts.artworks.edit', $w->id))->assertInertia(fn (Assert $page) => $page->where('pictures.0.rights.status', 'not_checked')->where('pictures.0.rights.shown', false)->has('pictures.0.license_url'));
    }
}
