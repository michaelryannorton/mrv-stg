<?php

namespace Tests\Feature\PublicPages;

use App\Models\Artist;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Models\Media;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Support\ArtDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The art dashboard (administrators and editors) and an artist's own page, with the approval step between them. */
class ArtDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true]);
        Storage::fake('public');
    }

    private function user(?string $role = null): User
    {
        $user = User::factory()->create();

        return $role ? $user->assignRole($role) : $user;
    }

    private function artist(?User $user = null): Artist
    {
        $artist = Artist::create(['code' => 'T'.fake()->unique()->numberBetween(1, 99999), 'name' => fake()->name()]);
        if ($user) {
            $artist->forceFill(['user_id' => $user->id])->save();
        }

        return $artist;
    }

    private function work(array $columns = [], ?Artist $artist = null): Artwork
    {
        $work = Artwork::create($columns + ['code' => 'T'.fake()->unique()->numberBetween(1, 99999), 'title' => 'A wall', 'type' => 'Mural', 'town' => 'Victorville']);
        if ($artist) {
            $work->artists()->attach($artist);
        }

        return $work;
    }

    /** Every route of a group, with any numbers filled in, as [method, address]. @return list<array{0: string, 1: string}> */
    private function routesNamed(string $prefix): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route) => str_starts_with($route->getName() ?? '', $prefix))
            ->map(fn (LaravelRoute $route) => [$route->methods()[0], '/'.preg_replace('/\{\w+\??\}/', '1', $route->uri())])
            ->values()->all();
    }

    public function test_the_art_dashboard_is_for_administrators_and_editors_only(): void
    {
        $routes = $this->routesNamed('arts.');
        $this->assertGreaterThanOrEqual(17, count($routes));

        foreach ($routes as [$method, $path]) {
            $this->call($method, $path)->assertRedirect(route('login'));
        }
        foreach ([null, 'curator', 'artist', 'organization_manager'] as $role) {
            $this->actingAs($this->user($role));
            foreach ($routes as [$method, $path]) {
                $this->call($method, $path)->assertForbidden();
            }
        }
        foreach (['administrator', 'editor'] as $role) {
            $this->actingAs($this->user($role));
            foreach (['arts.artworks.index', 'arts.artworks.create', 'arts.artists.index', 'arts.artists.create', 'arts.changes.index', 'arts.permissions'] as $name) {
                $this->get(route($name))->assertOk();
            }
        }
    }

    public function test_an_editor_adds_and_edits_an_artwork_and_the_public_page_follows(): void
    {
        $this->actingAs($this->user('editor'));
        $first = $this->artist();
        $second = $this->artist();

        $this->post(route('arts.artworks.store'), [
            'title' => 'New mural', 'type' => 'Mural', 'town' => 'Barstow', 'status' => 'current', 'latitude' => '34.9', 'longitude' => '-117.02',
            'themes' => 'trains, desert', 'sources' => "City page | https://example.test/a\nhttps://www.example.org/b", 'artist_ids' => [$second->id, $first->id],
        ])->assertSessionHasNoErrors();

        $work = Artwork::where('title', 'New mural')->firstOrFail();
        $this->assertMatchesRegularExpression('/^W\d{4}$/', $work->code);
        $this->assertSame('recorded', $work->precision);
        $this->assertSame(['trains', 'desert'], $work->themes);
        $this->assertSame([['title' => 'City page', 'url' => 'https://example.test/a'], ['title' => 'example.org', 'url' => 'https://www.example.org/b']], $work->sources);
        $this->assertSame([$second->id, $first->id], $work->artists->pluck('id')->all());

        $this->put(route('arts.artworks.update', $work), ['title' => 'Renamed', 'type' => 'Mural', 'town' => 'Barstow', 'status' => 'removed', 'artist_ids' => []])
            ->assertSessionHasNoErrors();

        $this->get('/public-art/'.$work->code)->assertInertia(
            fn (Assert $page) => $page->where('artwork.title', 'Renamed')->where('artwork.statusLabel', 'No longer there')->where('artwork.point', null)->has('artwork.artists', 0),
        );
        $this->get(route('arts.artworks.edit', $work))->assertOk();
    }

    public function test_addresses_that_are_not_web_addresses_are_refused(): void
    {
        $this->actingAs($this->user('editor'));
        $artist = $this->artist();

        $this->put(route('arts.artists.update', $artist), ['name' => 'A', 'website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
        $this->put(route('arts.artists.update', $artist), ['name' => 'A', 'links' => 'Click | javascript:alert(1)'])->assertSessionHasErrors('links');
        $this->put(route('arts.artworks.update', $this->work()), ['title' => 'A', 'type' => 'Mural', 'town' => 'B', 'status' => 'current', 'sources' => 'data:text/html,x'])
            ->assertSessionHasErrors('sources');
        $this->post(route('arts.pictures.store'), ['artist_id' => $artist->id, 'url' => 'javascript:alert(1)', 'credit' => 'x'])->assertSessionHasErrors('url');
    }

    public function test_a_picture_is_uploaded_approved_and_removed(): void
    {
        $this->actingAs($this->user('editor'));
        $work = $this->work();

        $this->post(route('arts.pictures.store'), ['artwork_id' => $work->id, 'picture' => UploadedFile::fake()->image('wall.jpg', 800, 600), 'credit' => 'Me'])
            ->assertSessionHasNoErrors();
        $picture = ArtPicture::firstOrFail();
        $this->assertFalse($picture->approved);
        $this->assertStringStartsWith('/storage/media/', $picture->forPage()['url']);
        $this->get(route('arts.permissions'))->assertInertia(fn (Assert $page) => $page->has('pictures', 1));

        $this->put(route('arts.pictures.update', $picture), ['credit' => 'Me', 'approved' => true])->assertSessionHasNoErrors();
        $this->assertTrue($picture->fresh()->approved);

        // The library will not delete a picture an art page uses.
        $this->delete(route('content.media.destroy', Media::firstOrFail()))->assertSessionHasErrors('delete');

        $this->delete(route('arts.pictures.destroy', $picture))->assertSessionHasNoErrors();
        $this->assertSame(0, ArtPicture::count());
        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_administrator_invites_an_artist_and_ties_the_account_to_one_page(): void
    {
        Notification::fake();
        $this->actingAs($this->user('administrator'));
        $artist = $this->artist();
        $taken = $this->artist($this->user('artist'));

        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'role' => 'artist'])->assertSessionHasErrors('artist_id');
        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'role' => 'artist', 'artist_id' => $taken->id])
            ->assertSessionHasErrors('artist_id');
        $this->assertDatabaseMissing('users', ['email' => 'n@example.test']);

        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'role' => 'artist', 'artist_id' => $artist->id])
            ->assertSessionHasNoErrors();
        $invited = User::where('email', 'n@example.test')->firstOrFail();
        $this->assertSame($invited->id, $artist->fresh()->user_id);
        Notification::assertSentTo($invited, UserInvitation::class, fn (UserInvitation $mail) => str_contains(implode(' ', $mail->toMail($invited)->introLines), 'your artist page'));

        $this->put(route('admin.users.update', $invited), ['role' => 'curator'])->assertSessionHasNoErrors();
        $this->assertNull($artist->fresh()->user_id);
    }

    public function test_an_artist_edits_only_their_own_page_and_nothing_shows_until_approved(): void
    {
        $user = $this->user('artist');
        $artist = $this->artist($user);
        $other = $this->artist();
        $this->actingAs($user);

        $this->get(route('artist-page.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('artist.code', $artist->code)->where('waiting', false));
        $this->get(route('arts.artists.edit', $artist))->assertForbidden();

        $this->put(route('artist-page.update'), ['name' => $artist->name, 'bio' => 'I paint walls.', 'links' => 'Instagram | https://instagram.example/me'])
            ->assertSessionHasNoErrors();
        $change = ArtistChange::firstOrFail();
        $this->assertSame(['links', 'bio'], array_keys($change->changes));
        $this->assertSame('', (string) $artist->fresh()->bio);
        $this->assertSame('', (string) $other->fresh()->bio);

        // A second edit replaces the first request.
        $this->put(route('artist-page.update'), ['name' => $artist->name, 'bio' => 'I paint walls and doors.'])->assertSessionHasNoErrors();
        $this->assertSame(1, ArtistChange::count());
        $change = ArtistChange::firstOrFail();

        $this->post(route('arts.changes.approve', $change))->assertForbidden();

        $this->actingAs($this->user('editor'));
        $this->get(route('arts.changes.index'))->assertInertia(fn (Assert $page) => $page->has('changes', 1)->where('changes.0.fields.0.after', 'I paint walls and doors.'));
        $this->post(route('arts.changes.approve', $change))->assertSessionHasNoErrors();
        $this->assertSame('I paint walls and doors.', $artist->fresh()->bio);
        $this->post(route('arts.changes.approve', $change))->assertNotFound();
    }

    public function test_a_declined_change_is_not_applied_and_the_artist_sees_why(): void
    {
        $user = $this->user('artist');
        $artist = $this->artist($user);

        $this->actingAs($user)->put(route('artist-page.update'), ['name' => 'Another name']);
        $this->actingAs($this->user('editor'))->post(route('arts.changes.decline', ArtistChange::firstOrFail()), ['note' => 'Please keep your name.']);

        $this->assertSame($artist->name, $artist->fresh()->name);
        $this->actingAs($user)->get(route('artist-page.edit'))->assertInertia(fn (Assert $page) => $page->where('declined', 'Please keep your name.'));
    }

    public function test_an_artists_photo_waits_for_approval_and_can_only_be_of_their_own_work(): void
    {
        $user = $this->user('artist');
        $artist = $this->artist($user);
        $mine = $this->work([], $artist);
        $theirs = $this->work();
        $this->actingAs($user);
        $photo = fn () => UploadedFile::fake()->image('me.jpg', 600, 600);

        $this->post(route('artist-page.pictures.store'), ['picture' => $photo(), 'artwork_id' => $theirs->id, 'credit' => 'Me', 'mine' => true])
            ->assertSessionHasErrors('artwork_id');
        $this->post(route('artist-page.pictures.store'), ['picture' => $photo(), 'credit' => 'Me'])->assertSessionHasErrors('mine');
        $this->post(route('artist-page.pictures.store'), ['picture' => $photo(), 'artwork_id' => $mine->id, 'credit' => 'Me', 'mine' => true])
            ->assertSessionHasNoErrors();

        $picture = ArtPicture::firstOrFail();
        $this->assertTrue($picture->in_review);
        $this->assertSame([], (new ArtDirectory)->artwork($mine->code)['artwork']['pictures']);

        $this->actingAs($this->user('editor'))->put(route('arts.pictures.update', $picture), ['credit' => 'Me', 'approved' => true]);
        $this->assertCount(1, (new ArtDirectory)->artwork($mine->code)['artwork']['pictures']);

        // Another artist cannot take it down; its sender can.
        $stranger = $this->user('artist');
        $this->artist($stranger);
        $this->actingAs($stranger)->delete(route('artist-page.pictures.destroy', $picture))->assertNotFound();
        $this->actingAs($user)->delete(route('artist-page.pictures.destroy', $picture))->assertSessionHasNoErrors();
        $this->assertSame(0, ArtPicture::count());
    }

    public function test_an_artist_account_opens_no_other_working_screen(): void
    {
        $user = $this->user('artist');
        $this->artist($user);
        $this->actingAs($user);

        foreach (['/curate', '/curate/profile', '/content/pages', '/content/media', '/admin/users', '/manage/arts/artworks'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_an_account_with_no_artist_page_gets_nothing(): void
    {
        $this->actingAs($this->user('artist'))->get(route('artist-page.edit'))->assertNotFound();
        $this->actingAs($this->user('editor'))->get(route('artist-page.edit'))->assertForbidden();
        $this->actingAs($this->user('curator'))->put(route('artist-page.update'), ['name' => 'x'])->assertForbidden();
    }
}
