<?php

namespace Tests\Feature\Collections;

use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Models\Listing;
use App\Models\Market;
use App\Models\PlacePicture;
use App\Models\RecordRevision;
use App\Support\Collections\Collections;
use App\Support\Collections\PictureWatch;
use App\Support\Galleries\GalleryDirectory;
use App\Support\Markets\MarketDirectory;
use App\Support\Outdoors\OutingDirectory;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pictures on Outdoors, Art Galleries and Farmers Markets: the rule, the declaration, the rights and what the public pages are sent. */
class PlacePicturesTest extends CollectionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    private function market(array $extra = []): Market
    {
        return Market::create(['slug' => 'pic-market', 'name' => 'Pic Market', 'city' => 'Hesperia', 'region' => 'Victor Valley', 'seasons' => [], ...$extra]);
    }

    private function details(array $extra = []): array
    {
        return ['kind' => 'place', 'alt' => 'A lake', 'creator' => 'Pat', 'license' => 'CC BY 4.0', 'source_url' => 'https://commons.example/a', 'approved' => true, ...$extra];
    }

    public function test_an_editor_adds_a_picture_only_with_the_box_ticked_and_the_declaration_is_kept(): void
    {
        Storage::fake('public');
        $o = $this->outing();
        $editor = $this->collectionEditor(['outdoors']);
        $file = fn () => UploadedFile::fake()->image('a.jpg', 600, 400);

        $this->actingAs($editor)->post(route('outdoors.manage.pictures.store', $o), [...$this->details(), 'picture' => $file()])->assertSessionHasErrors('no_ai');
        $this->assertSame(0, $o->pictures()->count());

        $this->actingAs($editor)->post(route('outdoors.manage.pictures.store', $o), [...$this->details(), 'picture' => $file(), 'no_ai' => true])->assertSessionHasNoErrors();
        $picture = $o->pictures()->firstOrFail();
        $this->assertSame('outing', $picture->pictureable_type);
        $this->assertTrue($picture->is_main);
        $this->assertTrue(ImageDeclaration::exists('place_picture', $picture->id));
        $row = DB::table('image_declarations')->where('subject', 'place_picture')->where('subject_id', $picture->id)->first();
        $this->assertSame($editor->id, $row->user_id);
        $this->assertSame(ImageDeclaration::VERSION, (int) $row->statement_version);
    }

    public function test_a_complete_open_license_attribution_clears_the_picture_without_a_person(): void
    {
        Storage::fake('public');
        $o = $this->outing();

        $this->actingAs($this->collectionEditor(['outdoors']))->post(route('outdoors.manage.pictures.store', $o), [
            ...$this->details(), 'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'no_ai' => true, 'rights_status' => 'not_checked',
        ])->assertSessionHasNoErrors();

        $picture = $o->pictures()->firstOrFail();
        $this->assertSame('cleared', $picture->rights_status);
        $this->assertSame('open_license', $picture->rights_basis);
        $this->assertSame('import', $picture->rights_source);
        $this->assertNull($picture->rights_checked_by);
        $this->assertTrue($picture->isShown());
    }

    public function test_a_picture_without_a_source_or_with_a_permission_license_is_not_cleared_automatically(): void
    {
        Storage::fake('public');
        $o = $this->outing();
        $editor = $this->collectionEditor(['outdoors']);

        foreach ([['source_url' => ''], ['license' => 'Shared by the artist'], ['creator' => ''], ['license' => 'All rights reserved']] as $change) {
            $this->actingAs($editor)->post(route('outdoors.manage.pictures.store', $o), [
                ...$this->details($change), 'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'no_ai' => true,
            ]);
        }
        $this->assertSame(0, $o->pictures()->where('rights_status', 'cleared')->count());
    }

    public function test_a_photograph_of_a_work_of_art_is_cleared_only_by_an_administrator(): void
    {
        Storage::fake('public');
        $g = $this->gallery();
        $send = fn ($user) => $this->actingAs($user)->post(route('galleries.manage.pictures.store', $g), [
            ...$this->details(['kind' => 'work']), 'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'no_ai' => true,
            'rights_status' => 'cleared', 'rights_basis' => 'open_license',
        ]);

        $send($this->collectionEditor(['galleries']))->assertSessionHasErrors('rights_basis');
        $this->assertSame(0, $g->pictures()->count());
        $send($this->person('administrator'))->assertSessionHasNoErrors();
        $this->assertSame(1, $g->pictures()->where('rights_status', 'cleared')->count());
    }

    public function test_a_place_needs_a_shown_picture_to_be_marked_complete_and_to_be_made_public(): void
    {
        $o = $this->outing('Bare Park', ['summary' => 'A park.', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'page', 'sources' => [['label' => 'County', 'url' => 'https://example.org/p']]]);
        $editor = $this->person('editor');
        $admin = $this->person('administrator');

        $this->actingAs($editor)->post(route('outdoors.manage.review', $o->id), ['action' => 'complete'])->assertSessionHas('error');
        $this->shownPicture($o);
        $this->actingAs($editor)->post(route('outdoors.manage.review', $o->id), ['action' => 'complete'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('outdoors.manage.review', $o->id), ['action' => 'publish'])->assertSessionHas('success');
        $this->assertSame('public', $o->fresh()->review_state);
    }

    public function test_removing_or_unticking_the_last_shown_picture_returns_a_public_record_in_the_same_save(): void
    {
        $o = $this->readyOuting();
        $o->update(['review_state' => 'public', 'is_hidden' => false]);
        $picture = $o->pictures()->firstOrFail();
        $editor = $this->collectionEditor(['outdoors']);

        $this->actingAs($editor)->put(route('outdoors.manage.pictures.update', $picture), [...$this->details(), 'approved' => false, 'rights_status' => 'cleared', 'rights_basis' => 'open_license'])
            ->assertSessionHas('success');
        $o->refresh();
        $this->assertSame('returned', $o->review_state);
        $this->assertTrue($o->is_hidden);
        $this->assertSame(PictureWatch::NOTE, RecordRevision::where('collection', 'outdoors')->where('record_id', $o->id)->latest('id')->value('note'));
    }

    public function test_a_part_shows_its_parents_picture_and_says_so(): void
    {
        $park = $this->readyOuting('Big Park');
        $park->update(['review_state' => 'public', 'is_hidden' => false]);
        $trail = $this->outing('Lake Trail', ['parent_id' => $park->id, 'review_state' => 'public', 'is_hidden' => false]);

        $this->assertFalse($trail->lacksPicture());
        $card = collect(app(OutingDirectory::class)->cards())->first();
        $this->assertSame('Big Park', $card['name']);
        $detail = app(OutingDirectory::class)->detail('lake-trail');
        $this->assertNotNull($detail['picture']);
        $this->assertStringContainsString('Big Park', $detail['picture']['label']);
    }

    public function test_outdoor_programs_need_a_picture_but_a_hold_does_not_and_gallery_programs_are_exempt(): void
    {
        $program = $this->outing('Guided Walk', ['kind' => 'Program']);
        $hold = $this->outing('Held Place', ['access' => 'hold']);
        $galleryProgram = $this->gallery('Art Group', ['kind' => 'program', 'state' => 'program']);
        $gallery = $this->gallery('Real Gallery');

        $this->assertTrue($program->lacksPicture());
        $this->assertFalse($hold->lacksPicture());
        $this->assertFalse($galleryProgram->lacksPicture());
        $this->assertTrue($gallery->lacksPicture());
    }

    public function test_an_open_site_lists_only_records_with_a_shown_picture_and_a_private_one_lists_all(): void
    {
        $with = $this->readyOuting('Pictured Park');
        $with->update(['review_state' => 'public', 'is_hidden' => false]);
        $this->outing('Bare Park', ['review_state' => 'public', 'is_hidden' => false]);
        $this->shownPicture($this->gallery('Pictured Gallery', ['review_state' => 'public', 'is_hidden' => false]));
        $this->gallery('Bare Gallery', ['review_state' => 'public', 'is_hidden' => false]);
        $this->shownPicture($this->market(['review_state' => 'public', 'is_hidden' => false]));
        $this->market(['slug' => 'bare-market', 'name' => 'Bare Market', 'review_state' => 'public', 'is_hidden' => false]);

        $this->assertSame(['Pictured Park'], array_column(app(OutingDirectory::class)->cards(), 'name'));
        $this->assertSame(['Pictured Gallery'], array_column(app(GalleryDirectory::class)->cards(), 'name'));
        $this->assertSame(['Pic Market'], array_column(app(MarketDirectory::class)->cards(), 'name'));

        config(['app.invite_only' => true]);
        $this->assertCount(2, app(OutingDirectory::class)->cards());
        $this->assertCount(2, app(GalleryDirectory::class)->cards());
        $this->assertCount(2, app(MarketDirectory::class)->cards());
    }

    public function test_an_expired_picture_takes_a_record_off_an_open_site_without_a_scheduled_job(): void
    {
        $o = $this->readyOuting();
        $o->update(['review_state' => 'public', 'is_hidden' => false]);
        $this->assertCount(1, app(OutingDirectory::class)->cards());

        $o->pictures()->update(['rights_expires_on' => now('America/Los_Angeles')->subDay()->toDateString()]);
        $this->assertSame([], app(OutingDirectory::class)->cards());
    }

    public function test_deleting_a_record_deletes_its_picture_rows(): void
    {
        $o = $this->readyOuting();
        $this->assertSame(1, PlacePicture::count());
        $o->delete();
        $this->assertSame(0, PlacePicture::count());
    }

    public function test_the_return_command_takes_every_public_record_without_a_picture_off_the_page_and_a_dry_run_changes_nothing(): void
    {
        $bare = $this->outing('Bare Park', ['review_state' => 'public', 'is_hidden' => false]);
        $kept = $this->readyOuting('Pictured Park');
        $kept->update(['review_state' => 'public', 'is_hidden' => false]);
        $museum = Listing::create(['collection' => Listing::MUSEUMS, 'slug' => 'm', 'source_id' => 'M1', 'name' => 'Bare Museum', 'community' => 'Barstow', 'review_state' => 'public', 'is_hidden' => false]);
        $work = Artwork::create(['code' => 'X1', 'title' => 'Bare Mural', 'type' => 'Mural', 'town' => 'Barstow', 'review_state' => 'public', 'is_hidden' => false]);

        $this->artisan('records:return-without-picture', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('public', $bare->fresh()->review_state);

        $this->artisan('records:return-without-picture')->assertSuccessful();
        foreach ([$bare, $museum, $work] as $record) {
            $record->refresh();
            $this->assertSame('returned', $record->review_state);
            $this->assertTrue($record->is_hidden);
        }
        $this->assertSame('public', $kept->fresh()->review_state);
        $this->assertSame(PictureWatch::NOTE, RecordRevision::where('collection', 'outdoors')->where('record_id', $bare->id)->latest('id')->value('note'));
        $this->assertSame([], Collections::get('outdoors')->query()->where('review_state', 'public')->get()->filter(fn ($r) => PictureWatch::failing($r))->all());
    }

    public function test_the_clearing_command_clears_a_complete_open_license_picture_and_leaves_the_rest(): void
    {
        $work = Artwork::create(['code' => 'X2', 'title' => 'A Mural', 'type' => 'Mural', 'town' => 'Barstow']);
        $good = ArtPicture::create(['artwork_id' => $work->id, 'url' => 'https://example.org/a.jpg', 'credit' => 'Pat', 'license' => 'CC BY 4.0', 'link' => 'https://example.org/p', 'approved' => false]);
        $noSource = ArtPicture::create(['artwork_id' => $work->id, 'url' => 'https://example.org/b.jpg', 'credit' => 'Pat', 'license' => 'CC BY 4.0', 'link' => '', 'approved' => false]);
        $permission = ArtPicture::create(['artwork_id' => $work->id, 'url' => 'https://example.org/c.jpg', 'credit' => 'Pat', 'license' => 'Shared by the artist', 'link' => 'https://example.org/p', 'approved' => false]);

        $this->artisan('pictures:clear-listed', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('not_checked', $good->fresh()->rights_status);

        $this->artisan('pictures:clear-listed')->assertSuccessful();
        $this->assertTrue($good->fresh()->isShown());
        $this->assertSame('import', $good->fresh()->rights_source);
        $this->assertSame('not_checked', $noSource->fresh()->rights_status);
        $this->assertSame('not_checked', $permission->fresh()->rights_status);
        $this->assertNull(PictureRights::qualifies('Shared by the artist', 'Pat', 'https://example.org'));
    }

    public function test_the_edit_screens_send_the_pictures_and_the_rights_screen_lists_them(): void
    {
        $o = $this->readyOuting();
        $admin = $this->person('administrator');

        $this->actingAs($admin)->get(route('outdoors.manage.edit', $o))->assertInertia(fn ($p) => $p->has('pictures', 1)->where('pictures.0.rights.shown', true));
        $this->actingAs($admin)->get('/admin/picture-rights?collection=outdoors')->assertOk()->assertInertia(fn ($p) => $p->where('counts.pictures', 1)->where('counts.public_without_picture', 0));
    }

    public function test_a_picture_from_another_type_of_record_cannot_be_changed_through_this_route(): void
    {
        $g = $this->gallery();
        $picture = $this->shownPicture($g);

        $this->actingAs($this->person('administrator'))->delete(route('outdoors.manage.pictures.destroy', $picture))->assertNotFound();
        $this->assertSame(1, PlacePicture::count());
    }
}
