<?php

namespace Tests\Feature\Museums;

use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\Media;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use App\Support\Listings\ListingDirectory;
use App\Support\Listings\ListingPictures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Pictures on the cards and pages: the import, what is sent, the credit, and which picture a card may use. */
class MuseumPicturesTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        Storage::fake('public');
        $this->folder = sys_get_temp_dir().'/museum-pictures-'.uniqid();
        File::makeDirectory($this->folder.'/pictures', 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function listing(array $with = []): Listing
    {
        return Listing::create([...[
            'collection' => Listing::MUSEUMS, 'slug' => 'test-museum', 'source_id' => 'M9999', 'name' => 'Test Museum', 'community' => 'Barstow',
            'visit_mode' => 'walk_in', 'is_hidden' => false,
        ], ...$with]);
    }

    /** Writes a small JPEG and returns its file name. */
    private function jpeg(string $name): string
    {
        $image = imagecreatetruecolor(40, 30);
        imagejpeg($image, $this->folder.'/pictures/'.$name);

        return $name;
    }

    /** @return array<string, mixed> */
    private function entry(string $asset, string $kind, array $changes = []): array
    {
        return [...[
            'asset_id' => $asset, 'file' => $this->jpeg("{$asset}.jpg"), 'kind' => $kind, 'position' => 0,
            'caption' => "Caption {$asset}", 'alt' => "Alt {$asset}", 'creator' => 'Sanfel', 'provider' => 'Wikimedia Commons',
            'license' => 'CC BY-SA 4.0', 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0', 'source_url' => 'https://commons.wikimedia.org/wiki/File:X.jpg',
            'rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import',
        ], ...$changes];
    }

    /** @param  array<string, list<array<string, mixed>>>  $seed */
    private function importPictures(array $seed, array $options = []): void
    {
        file_put_contents($this->folder.'/pictures.json', json_encode($seed));
        $this->artisan('museums:import', ['--pictures-file' => $this->folder.'/pictures.json', '--confirm-no-ai' => true, ...$options])->assertSuccessful();
    }

    private function seedFile(): string
    {
        $file = $this->folder.'/museums.json';
        $row = json_decode((string) file_get_contents(resource_path('data/museums/museums.json')), true)[0];
        file_put_contents($file, json_encode([$row]));

        return $file;
    }

    public function test_the_import_adds_each_picture_once_and_an_edit_is_not_undone(): void
    {
        $file = $this->seedFile();
        $id = json_decode((string) file_get_contents($file), true)[0]['id'];
        $seed = [$id => [$this->entry('A1', 'venue', ['is_main' => true]), $this->entry('A2', 'area', ['position' => 1, 'is_main' => false])]];

        $this->importPictures($seed, ['--file' => $file]);
        $listing = Listing::where('source_id', $id)->first();
        $this->assertSame(2, $listing->pictures()->count());
        $this->assertTrue($listing->pictures()->where('asset_id', 'A1')->first()->is_main);
        $this->assertTrue((bool) $listing->pictures()->where('asset_id', 'A1')->first()->approved);

        // An editor removes one and changes the other; running the import again leaves both alone.
        ListingPicture::where('asset_id', 'A2')->first()->delete();
        $listing->pictures()->where('asset_id', 'A1')->update(['caption' => 'Edited']);
        $this->importPictures($seed, ['--file' => $file]);

        $this->assertSame(1, $listing->pictures()->count());
        $this->assertSame('Edited', $listing->pictures()->first()->caption);
    }

    public function test_a_dry_run_counts_pictures_and_writes_nothing(): void
    {
        $file = $this->seedFile();
        $id = json_decode((string) file_get_contents($file), true)[0]['id'];

        $this->importPictures([$id => [$this->entry('A1', 'venue', ['is_main' => true])]], ['--file' => $file, '--dry-run' => true]);

        $this->assertSame(0, Listing::count());
        $this->assertSame(0, ListingPicture::count());
        $this->assertSame(0, Media::count());
    }

    public function test_the_card_gets_its_main_picture_and_the_page_gets_up_to_six_with_the_main_first(): void
    {
        $listing = $this->listing();
        $pictures = app(ListingPictures::class);
        $kinds = ['area', 'venue', 'inside', 'site', 'history', 'area', 'venue', 'inside'];
        foreach ($kinds as $i => $kind) {
            $pictures->addFile($listing, $this->folder.'/pictures/'.$this->jpeg("P{$i}.jpg"), "P{$i}.jpg", [...$this->entry("P{$i}", $kind), 'approved' => true, 'position' => $i]);
        }
        $main = $listing->pictures()->where('asset_id', 'P6')->first();
        $pictures->makeMain($main);

        $card = app(ListingDirectory::class)->cards(Listing::MUSEUMS)[0];
        $this->assertNotNull($card['picture']);
        $this->assertStringStartsWith('/storage/media/', $card['picture']['src']);

        $detail = app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'test-museum');
        $this->assertCount(6, $detail['pictures']);
        $this->assertSame($card['picture']['src'], $detail['pictures'][0]['src']);
    }

    public function test_only_a_picture_of_the_museum_can_be_the_card_picture_without_an_editor_choosing_it(): void
    {
        $listing = $this->listing();
        $pictures = app(ListingPictures::class);
        $pictures->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('H.jpg'), 'H.jpg', [...$this->entry('H', 'history'), 'approved' => true]);

        $this->assertNull(app(ListingDirectory::class)->cards(Listing::MUSEUMS)[0]['picture']);
        $this->assertSame('A historic photograph of the region, not the museum itself', app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'test-museum')['pictures'][0]['label']);

        $pictures->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('V.jpg'), 'V.jpg', [...$this->entry('V', 'venue'), 'approved' => true]);
        $this->assertNotNull(app(ListingDirectory::class)->cards(Listing::MUSEUMS)[0]['picture']);
        // The venue picture is now the main one, so it comes first and has no label.
        $this->assertNull(app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'test-museum')['pictures'][0]['label']);
    }

    public function test_an_unapproved_picture_is_sent_only_while_the_site_is_private(): void
    {
        $listing = $this->listing();
        app(ListingPictures::class)
            ->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('U.jpg'), 'U.jpg', [...$this->entry('U', 'venue'), 'approved' => false]);

        // With no picture that may be shown, the museum is not listed once the site is open.
        $this->assertSame([], app(ListingDirectory::class)->cards(Listing::MUSEUMS));
        $this->assertNull(app(ListingDirectory::class)->detail(Listing::MUSEUMS, 'test-museum'));

        config(['app.invite_only' => true]);
        $this->assertNotNull(app(ListingDirectory::class)->cards(Listing::MUSEUMS)[0]['picture']);
    }

    public function test_the_credit_reaches_the_page_and_a_non_web_address_is_dropped(): void
    {
        $listing = $this->listing();
        app(ListingPictures::class)->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('C.jpg'), 'C.jpg', [
            ...$this->entry('C', 'venue', ['license_url' => 'javascript:alert(1)']), 'approved' => true,
        ]);

        $this->get('/museums/test-museum')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('museum.pictures.0.creator', 'Sanfel')
            ->where('museum.pictures.0.provider', 'Wikimedia Commons')
            ->where('museum.pictures.0.license', 'CC BY-SA 4.0')
            ->where('museum.pictures.0.license_url', null)
            ->where('museum.pictures.0.source_url', 'https://commons.wikimedia.org/wiki/File:X.jpg')
            ->where('museum.pictures.0.alt', 'Alt C'));
    }

    public function test_removing_the_card_picture_promotes_the_next_picture_of_the_museum(): void
    {
        $listing = $this->listing();
        $service = app(ListingPictures::class);
        $first = $service->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('F.jpg'), 'F.jpg', [...$this->entry('F', 'venue'), 'approved' => true]);
        $second = $service->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('S.jpg'), 'S.jpg', [...$this->entry('S', 'inside'), 'approved' => true]);
        $this->assertTrue($first->is_main);
        $this->assertFalse($second->fresh()->is_main);

        $service->remove($first);

        $this->assertTrue($second->fresh()->is_main);
        $this->assertSame(1, Media::count());
    }

    public function test_a_picture_in_use_on_a_museum_page_cannot_be_deleted_from_the_library(): void
    {
        $listing = $this->listing();
        $picture = app(ListingPictures::class)
            ->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('L.jpg'), 'L.jpg', [...$this->entry('L', 'venue'), 'approved' => true]);

        $this->expectException(ContentException::class);
        app(MediaStore::class)->delete($picture->media);
    }

    public function test_a_link_preview_names_the_museum_and_uses_a_picture_of_the_museum_itself(): void
    {
        $listing = $this->listing(['summary' => 'A railroad museum.']);
        $pictures = app(ListingPictures::class);
        $pictures->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('H.jpg'), 'H.jpg', [...$this->entry('H', 'history'), 'approved' => true]);

        // Only a picture of the region: the preview keeps the site's own picture, not a regional one.
        $html = $this->get('/museums/test-museum')->assertOk()->getContent();
        $this->assertStringContainsString('<meta property="og:title" content="Test Museum', $html);
        $this->assertStringContainsString('content="A railroad museum."', $html);
        $this->assertStringNotContainsString('/storage/media/', explode('</head>', $html)[0]);

        $pictures->addFile($listing, $this->folder.'/pictures/'.$this->jpeg('V.jpg'), 'V.jpg', [...$this->entry('V', 'venue'), 'approved' => true]);
        $html = explode('</head>', $this->get('/museums/test-museum')->getContent())[0];
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/storage/media/#', $html);
        $this->assertStringContainsString('og:image:alt" content="Alt V"', $html);
    }
}
