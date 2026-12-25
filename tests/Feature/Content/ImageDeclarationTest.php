<?php

namespace Tests\Feature\Content;

use App\Models\ArtPicture;
use App\Models\Listing;
use App\Models\User;
use App\Rules\ImageDeclared;
use App\Support\Pictures\ImageDeclaration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Every upload of an image carries a ticked box saying it was not created or altered by AI tools, and the server keeps who ticked it. */
class ImageDeclarationTest extends TestCase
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

    public function test_the_page_picture_library_refuses_an_image_without_the_box_and_keeps_the_declaration_with_it(): void
    {
        $photo = fn () => UploadedFile::fake()->image('a.jpg', 600, 400);

        $this->actingAs($this->admin)->post(route('content.media.store'), ['picture' => $photo()])->assertSessionHasErrors(['no_ai' => ImageDeclaration::MESSAGE]);
        $this->actingAs($this->admin)->post(route('content.media.store'), ['picture' => $photo(), 'no_ai' => false])->assertSessionHasErrors('no_ai');
        $this->assertSame(0, DB::table('media')->count());
        $this->assertSame(0, DB::table('image_declarations')->count());

        $this->actingAs($this->admin)->post(route('content.media.store'), ['picture' => $photo(), 'no_ai' => true])->assertSessionHasNoErrors();
        $row = DB::table('image_declarations')->first();
        $this->assertSame('media', $row->subject);
        $this->assertSame($this->admin->id, $row->user_id);
        $this->assertSame('upload', $row->source);
        $this->assertSame(1, (int) $row->statement_version);
        $this->assertNotSame('', ImageDeclaration::STATEMENTS[$row->statement_version]);
    }

    public function test_a_museum_picture_is_refused_without_the_box(): void
    {
        $l = Listing::create(['collection' => Listing::MUSEUMS, 'slug' => 'm', 'source_id' => 'M1', 'name' => 'A Museum', 'community' => 'Barstow']);
        $send = fn (array $extra) => $this->actingAs($this->admin)->post(route('museums.manage.pictures.store', $l), [
            'picture' => UploadedFile::fake()->image('a.jpg', 600, 400), 'kind' => 'venue', 'alt' => 'A', 'creator' => 'Pat', 'license' => 'CC0',
            'source_url' => 'https://commons.example/a', ...$extra,
        ]);

        $send([])->assertSessionHasErrors('no_ai');
        $this->assertSame(0, $l->pictures()->count());
        $send(['no_ai' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $l->pictures()->count());
    }

    public function test_a_profile_picture_is_refused_without_the_box_but_a_profile_saved_without_a_picture_needs_none(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('profile.about'), ['bio' => 'Hello', 'city' => 'Barstow'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('profile.about'), ['bio' => 'Hello', 'city' => 'Barstow', 'picture' => UploadedFile::fake()->image('me.jpg', 400, 400)])
            ->assertSessionHasErrors('no_ai');
        $this->actingAs($user)->post(route('profile.about'), ['bio' => 'Hello', 'city' => 'Barstow', 'picture' => UploadedFile::fake()->image('me.jpg', 400, 400), 'no_ai' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame('profile_picture', DB::table('image_declarations')->value('subject'));
    }

    public function test_the_rule_only_asks_when_an_image_or_an_address_is_present(): void
    {
        $rules = ['no_ai' => [new ImageDeclared(['picture'], ['url'])]];

        $this->assertTrue(Validator::make(['name' => 'x'], $rules)->passes());
        $this->assertTrue(Validator::make(['url' => ''], $rules)->passes());
        $this->assertFalse(Validator::make(['url' => 'https://example.org/a.jpg'], $rules)->passes());
        $this->assertTrue(Validator::make(['url' => 'https://example.org/a.jpg', 'no_ai' => '1'], $rules)->passes());
        $this->assertFalse(Validator::make(['picture' => UploadedFile::fake()->image('a.jpg')], $rules)->passes());
    }

    public function test_the_art_import_adds_pictures_only_with_the_statement_and_keeps_a_declaration_for_each(): void
    {
        $this->artisan('art:import')->assertSuccessful();

        try {
            $this->artisan('art:import', ['--apply' => true])->run();
            $this->fail('The import added pictures without the statement.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('--confirm-no-ai', $e->getMessage());
        }
        $this->assertSame(0, DB::table('art_pictures')->count());

        $this->artisan('art:import', ['--apply' => true, '--confirm-no-ai' => true])->assertSuccessful();
        $pictures = DB::table('art_pictures')->count();
        $this->assertGreaterThan(0, $pictures);
        $this->assertSame($pictures, DB::table('image_declarations')->where('subject', 'art_picture')->where('source', 'import')->whereNull('user_id')->count());
    }

    public function test_the_rights_screen_lists_pictures_without_a_declaration_and_confirming_adds_an_audit_record(): void
    {
        $this->artisan('art:import', ['--apply' => true, '--confirm-no-ai' => true])->assertSuccessful();
        $picture = ArtPicture::query()->firstOrFail();
        DB::table('image_declarations')->where('subject', 'art_picture')->where('subject_id', $picture->id)->delete();
        $picture->update(['rights_status' => 'cleared', 'rights_basis' => 'open_license', 'rights_source' => 'import']);

        $this->actingAs($this->admin)->get('/admin/picture-rights?collection=public-art&flag=no_declaration')
            ->assertInertia(fn ($page) => $page->where('counts.no_declaration', 1));

        $this->actingAs($this->admin)->post(route('admin.picture-rights.bulk'), ['collection' => 'public-art', 'action' => 'confirm', 'ids' => [$picture->id]])->assertSessionHas('success');
        $row = DB::table('image_declarations')->where('subject', 'art_picture')->where('subject_id', $picture->id)->first();
        $this->assertSame('audit', $row->source);
        $this->assertSame($this->admin->id, $row->user_id);
    }
}
