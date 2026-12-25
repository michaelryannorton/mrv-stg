<?php

namespace Tests\Feature\Content;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Support\Content\ContentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Role::findOrCreate('administrator');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('administrator');
    }

    /**
     * A JPEG with an EXIF block saying "turn a quarter turn to the right" (orientation 6) and holding a marker standing
     * for what a phone records, such as its location. The left half is red and the right half blue.
     */
    private function phonePhoto(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = ob_get_clean();

        $note = "SECRET-PLACE\0";
        // A TIFF block with two entries: Make (a text, stored after the entries) and Orientation.
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 2)
            .pack('vvVV', 0x010F, 2, strlen($note), 38)
            .pack('vvVvv', 0x0112, 3, 1, 6, 0)
            .pack('V', 0).$note;
        $exif = "Exif\0\0".$tiff;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        return UploadedFile::fake()->createWithContent('phone.jpg', $jpeg);
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->admin)->post(route('content.media.store'), ['picture' => $file, 'no_ai' => true]);
    }

    public function test_a_photo_is_turned_upright_resized_and_stripped_of_its_hidden_data(): void
    {
        $photo = $this->phonePhoto(2400, 1200);
        $this->assertSame(6, exif_read_data($photo->getRealPath())['Orientation']);
        $this->assertStringContainsString('SECRET-PLACE', file_get_contents($photo->getRealPath()));

        $this->upload($photo)->assertSessionHasNoErrors();

        $media = Media::sole();
        // 2400×1200 turned is 1200×2400: nothing is enlarged, and the largest copy is the picture's own width.
        $this->assertSame([480, 960, 1200], $media->widths);
        $this->assertSame([1200, 2400], [$media->width, $media->height]);
        foreach ($media->widths as $width) {
            $contents = Storage::disk('public')->get("media/{$media->key}/{$width}.webp");
            $this->assertStringNotContainsString('SECRET-PLACE', $contents);
            $this->assertStringNotContainsString('Exif', $contents);
            [$w, $h] = getimagesizefromstring($contents);
            $this->assertSame([$width, $width * 2], [$w, $h]);
        }
        // Turned to the right, the red left half is now on top.
        $copy = imagecreatefromstring(Storage::disk('public')->get("media/{$media->key}/480.webp"));
        $top = imagecolorsforindex($copy, imagecolorat($copy, 240, 100));
        $this->assertGreaterThan($top['blue'], $top['red']);
        $this->assertCount(3, Storage::disk('public')->allFiles('media'));
    }

    public function test_a_wide_picture_is_cut_to_the_largest_width(): void
    {
        $this->upload(UploadedFile::fake()->image('wide.png', 2000, 1000));

        $this->assertSame([480, 960, 1600], Media::sole()->widths);
        $this->assertSame([1600, 800], [Media::sole()->width, Media::sole()->height]);
    }

    public function test_other_files_are_refused(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('page.jpg', '<?php echo 1;'))->assertSessionHasErrors('picture');
        $this->upload(UploadedFile::fake()->image('moving.gif', 10, 10))->assertSessionHasErrors('picture');

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_details_are_saved_and_checked(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        $media = Media::sole();
        $this->assertCount(3, $media->missingDetails());

        $this->put(route('content.media.update', $media), ['license' => 'cc-by-nc', 'source_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors(['license', 'source_url']);
        $this->put(route('content.media.update', $media), ['alt' => 'A trail', 'credit' => 'Someone', 'license' => 'cc-by', 'source_url' => 'https://example.org/p'])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $media->refresh()->missingDetails());
        $this->assertSame('Someone (CC BY)', $media->creditLine());
    }

    private function pageUsing(array $block): array
    {
        $page = Page::create(['path' => 'x', 'name' => 'Trail page']);
        $versions = new PageVersions;
        $draft = $versions->save($page, ['title' => 'X', 'data' => ['content' => [$block]]], $this->admin, null);

        return [$page, $versions, $draft];
    }

    public function test_a_page_cannot_be_published_with_a_picture_lacking_credit_and_license(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        $media = Media::sole();
        [$page, $versions, $draft] = $this->pageUsing(['type' => 'Picture', 'props' => ['id' => 'p', 'media' => $media->id, 'shape' => 'photo']]);

        try {
            $versions->publish($page, $this->admin, $draft->token());
            $this->fail('Published a picture with no credit.');
        } catch (ContentException $e) {
            $this->assertStringContainsString('a credit', $e->getMessage());
        }
        $this->assertNull($versions->live($page));

        $media->update(['alt' => 'A trail', 'credit' => 'Someone', 'license' => 'own']);
        $published = $versions->publish($page, $this->admin, $draft->token());

        $props = $published->prepared['content'][0]['props'];
        $this->assertSame($media->url(), $props['src']);
        $this->assertSame($media->srcSet(), $props['srcSet']);
        $this->assertSame(['A trail', 'Someone', 600, 400], [$props['alt'], $props['credit'], $props['width'], $props['height']]);
        $this->assertArrayNotHasKey('media', $props);
    }

    public function test_a_library_picture_in_text_needs_the_same_details(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        [$page, $versions, $draft] = $this->pageUsing(['type' => 'RichText', 'props' => ['id' => 't', 'markdown' => '![x]('.Media::sole()->url().')']]);

        $this->expectException(ContentException::class);
        $versions->publish($page, $this->admin, $draft->token());
    }

    public function test_a_picture_in_use_cannot_be_deleted(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        $this->upload(UploadedFile::fake()->image('b.jpg', 600, 400));
        [$used, $free] = Media::orderBy('id')->get()->all();
        $this->pageUsing(['type' => 'RichText', 'props' => ['id' => 't', 'markdown' => '![x]('.$used->url(480).')']]);

        $this->delete(route('content.media.destroy', $used))->assertSessionHasErrors('delete');
        $this->assertNotSame([], Storage::disk('public')->allFiles("media/{$used->key}"));

        $this->delete(route('content.media.destroy', $free))->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('public')->allFiles("media/{$free->key}"));
        $this->assertSame(1, Media::count());
    }

    private function picture(): Media
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        $media = Media::latest('id')->first();
        $media->update(['alt' => 'A view', 'credit' => 'Someone', 'license' => 'own']);

        return $media;
    }

    private function blocks(?int $media): array
    {
        return ['title' => 'X', 'data' => ['content' => [['type' => 'Picture', 'props' => ['id' => 'p', 'media' => $media]]]]];
    }

    private function assertHeld(Media $media, string $where): void
    {
        $this->actingAs($this->admin)->delete(route('content.media.destroy', $media))->assertSessionHasErrors('delete');
        $this->assertStringContainsString("Trail page ({$where})", session('errors')->first('delete'));
        $this->assertTrue($media->exists());
        session()->forget('errors');
    }

    public function test_a_draft_a_scheduled_publish_and_the_published_page_each_hold_a_picture(): void
    {
        $media = $this->picture();
        $page = Page::create(['path' => 'x', 'name' => 'Trail page']);
        $versions = new PageVersions;
        $draft = $versions->save($page, $this->blocks($media->id), $this->admin, null);
        $this->assertHeld($media, 'draft');

        $versions->publish($page, $this->admin, $draft->token(), now()->addDay()->toImmutable());
        $this->assertHeld($media, 'scheduled');

        $versions->cancelSchedule($page);
        $versions->publish($page, $this->admin, $versions->draft($page)->token());
        $this->assertHeld($media, 'published');

        // Taken out of the draft only, the published page still holds it.
        $versions->save($page->refresh(), $this->blocks(null), $this->admin, null);
        $this->assertHeld($media, 'published');
    }

    public function test_a_picture_only_earlier_versions_use_can_be_deleted_and_restoring_one_leaves_it_empty(): void
    {
        $media = $this->picture();
        $page = Page::create(['path' => 'x', 'name' => 'Trail page']);
        $versions = new PageVersions;
        $first = $versions->publish($page, $this->admin, $versions->save($page, $this->blocks($media->id), $this->admin, null)->token());
        $this->travel(1)->minutes();
        $versions->publish($page, $this->admin, $versions->save($page, $this->blocks(null), $this->admin, null)->token());

        $this->actingAs($this->admin)->delete(route('content.media.destroy', $media))->assertSessionHasNoErrors();

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles("media/{$media->key}"));
        $restored = $versions->restore($page->refresh(), $first->refresh(), $this->admin, null);
        $this->assertNull($restored->data['content'][0]['props']['media']);
    }

    public function test_a_page_taken_offline_does_not_hold_a_picture_and_the_editor_opens_without_it(): void
    {
        $media = $this->picture();
        $page = Page::create(['path' => 'x', 'name' => 'Trail page', 'made' => true]);
        $versions = new PageVersions;
        $versions->publish($page, $this->admin, $versions->save($page, $this->blocks($media->id), $this->admin, null)->token());
        $this->travel(1)->minutes();
        $versions->takeOffline($page->refresh());

        $this->actingAs($this->admin)->delete(route('content.media.destroy', $media))->assertSessionHasNoErrors();

        $this->get(route('content.pages.edit', $page->id))->assertOk()->assertInertia(fn ($screen) => $screen
            ->where('content.data.content.0.props.media', null));
        $this->get(route('content.pages.preview', $page->id))->assertOk();
    }

    public function test_the_screen_lists_the_pictures(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));

        $this->get(route('content.media.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('content/media/index')
            ->has('pictures', 1)
            ->where('pictures.0.name', 'a.jpg')
            ->has('licenses', 5)
        );
    }

    public function test_pictures_in_the_front_page_blocks_are_filled_in_and_protected_like_any_other(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 600, 400));
        $media = Media::sole();
        $media->update(['alt' => 'A crater', 'credit' => 'Someone', 'license' => 'own']);
        [$page, $versions, $draft] = $this->pageUsing(['type' => 'HeroPhoto', 'props' => ['id' => 'h', 'media' => $media->id, 'caption' => 'Amboy']]);
        $draft = $versions->save($page, ['title' => 'X', 'data' => ['content' => [
            ['type' => 'HeroPhoto', 'props' => ['id' => 'h', 'media' => $media->id, 'caption' => 'Amboy']],
            ['type' => 'SpotlightCard', 'props' => ['id' => 's', 'media' => $media->id, 'page' => 'art']],
        ]]], $this->admin, $draft->token());

        $published = $versions->publish($page, $this->admin, $draft->token());

        foreach ($published->prepared['content'] as $block) {
            $this->assertSame([$media->url(), 'A crater', 600], [$block['props']['src'], $block['props']['alt'], $block['props']['width']]);
            $this->assertArrayNotHasKey('media', $block['props']);
        }
        $this->delete(route('content.media.destroy', $media))->assertSessionHasErrors('delete');
        $this->assertSame(1, Media::count());
    }
}
