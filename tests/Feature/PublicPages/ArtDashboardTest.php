<?php

namespace Tests\Feature\PublicPages;

use App\Models\Artist;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\Artwork;
use App\Models\Media;
use App\Models\User;
use App\Notifications\ArtReviewed;
use App\Notifications\ArtWaitingForReview;
use App\Notifications\UserInvitation;
use App\Support\ArtDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Carbon;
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
        $work = Artwork::create($columns + ['code' => 'T'.fake()->unique()->numberBetween(1, 99999), 'title' => 'A wall', 'type' => 'Mural', 'town' => 'Victorville', 'review_state' => 'public']);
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
        $this->assertGreaterThanOrEqual(26, count($routes));

        foreach ($routes as [$method, $path]) {
            $this->call($method, $path)->assertRedirect(route('login'));
        }
        foreach (['curator', 'artist', 'organization_manager'] as $role) {
            $this->actingAs($this->user($role));
            foreach ($routes as [$method, $path]) {
                $this->call($method, $path)->assertForbidden();
            }
        }
        foreach (['administrator', 'editor'] as $role) {
            $this->actingAs($this->user($role));
            foreach (['arts.artworks.index', 'arts.artworks.create', 'arts.artists.index', 'arts.artists.create', 'arts.shows.index', 'arts.shows.create', 'arts.changes.index', 'arts.permissions'] as $name) {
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
        // A new artwork starts In progress and is not on the pages until an administrator makes it Public.
        $this->assertSame('in_progress', $work->review_state);
        $this->assertTrue($work->is_hidden);
        $this->get('/public-art/'.$work->code)->assertNotFound();
        $work->update(['review_state' => 'public']);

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

        $this->post(route('arts.pictures.store'), ['artwork_id' => $work->id, 'no_ai' => true, 'picture' => UploadedFile::fake()->image('wall.jpg', 800, 600), 'credit' => 'Me'])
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

        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'roles' => ['artist']])->assertSessionHasErrors('artist_id');
        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'roles' => ['artist'], 'artist_id' => $taken->id])
            ->assertSessionHasErrors('artist_id');
        $this->assertDatabaseMissing('users', ['email' => 'n@example.test']);

        $this->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@example.test', 'roles' => ['artist'], 'artist_id' => $artist->id])
            ->assertSessionHasNoErrors();
        $invited = User::where('email', 'n@example.test')->firstOrFail();
        $this->assertSame($invited->id, $artist->fresh()->user_id);
        Notification::assertSentTo($invited, UserInvitation::class, fn (UserInvitation $mail) => str_contains(implode(' ', $mail->toMail($invited)->introLines), 'your artist page'));

        $this->put(route('admin.users.update', $invited), ['roles' => ['curator']])->assertSessionHasNoErrors();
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

        $this->post(route('artist-page.pictures.store'), ['no_ai' => true, 'picture' => $photo(), 'artwork_id' => $theirs->id, 'credit' => 'Me', 'mine' => true])
            ->assertSessionHasErrors('artwork_id');
        $this->post(route('artist-page.pictures.store'), ['no_ai' => true, 'picture' => $photo(), 'credit' => 'Me'])->assertSessionHasErrors('mine');
        $this->post(route('artist-page.pictures.store'), ['no_ai' => true, 'picture' => $photo(), 'artwork_id' => $mine->id, 'credit' => 'Me', 'mine' => true])
            ->assertSessionHasNoErrors();

        $picture = ArtPicture::firstOrFail();
        $this->assertTrue($picture->in_review);
        $this->assertSame([], (new ArtDirectory)->artwork($mine->code)['artwork']['pictures']);

        $this->actingAs($this->user('editor'))->put(route('arts.pictures.update', $picture), [
            'credit' => 'Me', 'approved' => true, 'license' => 'CC BY 4.0', 'link' => 'https://example.org/me', 'rights_status' => 'cleared', 'rights_basis' => 'open_license',
        ]);
        $this->assertCount(1, (new ArtDirectory)->artwork($mine->code)['artwork']['pictures']);

        // Another artist cannot take it down; its sender can.
        $stranger = $this->user('artist');
        $this->artist($stranger);
        $this->actingAs($stranger)->delete(route('artist-page.pictures.destroy', $picture))->assertNotFound();
        $this->actingAs($user)->delete(route('artist-page.pictures.destroy', $picture))->assertSessionHasNoErrors();
        $this->assertSame(0, ArtPicture::count());
    }

    public function test_an_editor_chooses_the_main_picture(): void
    {
        $this->actingAs($this->user('editor'));
        $work = $this->work();
        foreach (['one', 'two', 'three'] as $name) {
            $this->post(route('arts.pictures.store'), ['artwork_id' => $work->id, 'no_ai' => true, 'url' => "https://example.test/{$name}.jpg", 'credit' => $name]);
        }
        $shown = fn () => array_column((new ArtDirectory)->artwork($work->code)['artwork']['pictures'], 'credit');
        $this->assertSame(['one', 'two', 'three'], $shown());

        $this->post(route('arts.pictures.main', ArtPicture::where('credit', 'three')->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame(['three', 'one', 'two'], $shown());
    }

    public function test_reviewers_get_one_email_per_waiting_batch_and_the_artist_hears_the_result(): void
    {
        Notification::fake();
        $user = $this->user('artist');
        $artist = $this->artist($user);
        $editor = $this->user('editor');
        $administrator = $this->user('administrator');
        $curator = $this->user('curator');
        $invited = $this->user('editor');
        $invited->forceFill(['invited_at' => now()])->save();
        $photo = fn () => ['no_ai' => true, 'picture' => UploadedFile::fake()->image('me.jpg', 600, 600), 'credit' => 'Me', 'mine' => true];

        $this->actingAs($user);
        $this->put(route('artist-page.update'), ['name' => $artist->name, 'bio' => 'One.']);
        $this->put(route('artist-page.update'), ['name' => $artist->name, 'bio' => 'Two.']);
        $this->post(route('artist-page.pictures.store'), $photo());
        $this->post(route('artist-page.pictures.store'), $photo());

        Notification::assertSentToTimes($editor, ArtWaitingForReview::class, 1);
        Notification::assertSentToTimes($administrator, ArtWaitingForReview::class, 1);
        Notification::assertNotSentTo([$curator, $invited, $user], ArtWaitingForReview::class);

        $this->actingAs($editor);
        $this->post(route('arts.changes.decline', ArtistChange::firstOrFail()), ['note' => 'Shorter, please.']);
        Notification::assertSentTo($user, ArtReviewed::class, fn (ArtReviewed $mail) => $mail->result === ArtReviewed::DECLINED
            && in_array('Note: Shorter, please.', $mail->toMail($user)->introLines, true));

        [$first, $second] = ArtPicture::orderBy('id')->get()->all();
        $this->put(route('arts.pictures.update', $first), ['credit' => 'Me', 'approved' => true]);
        Notification::assertSentToTimes($user, ArtReviewed::class, 1);
        $this->delete(route('arts.pictures.destroy', $second));
        Notification::assertSentToTimes($user, ArtReviewed::class, 2);

        // Saving a picture that was already looked at says nothing.
        $this->put(route('arts.pictures.update', $first), ['credit' => 'Me too', 'approved' => true]);
        Notification::assertSentToTimes($user, ArtReviewed::class, 2);

        // With nothing left waiting, the next thing sent is announced again.
        $this->actingAs($user)->put(route('artist-page.update'), ['name' => $artist->name, 'bio' => 'Three.']);
        Notification::assertSentToTimes($editor, ArtWaitingForReview::class, 2);
        $this->actingAs($editor)->post(route('arts.changes.approve', ArtistChange::where('status', 'pending')->firstOrFail()));
        Notification::assertSentTo($user, ArtReviewed::class, fn (ArtReviewed $mail) => $mail->result === ArtReviewed::PUBLISHED);
    }

    public function test_the_emails_render_with_links_to_the_right_screens(): void
    {
        $user = $this->user('artist');

        $this->assertSame(route('arts.changes.index'), (new ArtWaitingForReview('Ann'))->toMail($user)->actionUrl);
        foreach ([ArtReviewed::PUBLISHED, ArtReviewed::DECLINED, ArtReviewed::PHOTOS] as $result) {
            $mail = (new ArtReviewed($result))->toMail($user);
            $this->assertSame(route('artist-page.edit'), $mail->actionUrl);
            $this->assertStringContainsString('Mojave River Valley', (string) $mail->render());
        }
    }

    public function test_research_wording_is_replaced_only_where_nobody_has_edited(): void
    {
        $this->artisan('art:import', ['--apply' => true, '--confirm-no-ai' => true])->assertSuccessful();
        $entries = json_decode(file_get_contents(resource_path('data/public-art/wording.json')), true);
        $notes = array_values(array_filter($entries, fn (array $e) => $e['field'] === 'access_notes' && $e['was'] !== ''));
        [$untouched, $edited] = [$notes[0], $notes[1]];

        // A fresh import is already clean; put the database in the state of one imported before the rewording.
        foreach ($entries as $e) {
            $model = $e['kind'] === 'artist' ? Artist::class : Artwork::class;
            $model::where('code', $e['code'])->update([$e['field'] => $e['was']]);
        }
        Artwork::where('code', $edited['code'])->update(['access_notes' => 'Written by an editor.']);
        $note = fn (string $code) => Artwork::where('code', $code)->value('access_notes');

        $this->artisan('art:reword')->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame($untouched['was'], $note($untouched['code']));

        $this->artisan('art:reword', ['--apply' => true])->expectsOutputToContain('1 edited since the import')->assertSuccessful();
        $this->assertSame($untouched['now'], $note($untouched['code']));
        $this->assertSame('Written by an editor.', $note($edited['code']));

        $this->artisan('art:reword')->expectsOutputToContain('Would change 0 fields')->assertSuccessful();
    }

    public function test_an_editor_adds_shows_and_the_artist_page_sorts_them_by_the_pacific_date(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 06:00', 'UTC')); // March 9 in the valley
        $this->actingAs($this->user('editor'));
        $ann = $this->artist();
        $ben = $this->artist();
        $add = fn (array $show) => $this->post(route('arts.shows.store'), $show + ['venue' => 'A café', 'artist_ids' => [$ann->id]])->assertSessionHasNoErrors();

        $add(['title' => 'Over', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-08']);
        $add(['title' => 'Last day', 'starts_on' => '2027-02-01', 'ends_on' => '2027-03-09']);
        $add(['title' => 'Coming', 'starts_on' => '2027-04-01', 'artist_ids' => [$ann->id, $ben->id]]);
        $add(['title' => 'Open ended']);

        $shows = (new ArtDirectory)->artist($ann->code)['shows'];
        $this->assertSame(['Open ended', 'Last day', 'Coming'], array_column($shows['current'], 'title'));
        $this->assertSame([false, false, true], array_column($shows['current'], 'coming'));
        $this->assertSame(['Over'], array_column($shows['past'], 'title'));
        $this->assertSame('January 1, 2027 to March 8, 2027', $shows['past'][0]['dates']);
        $this->assertSame($ben->name, $shows['current'][2]['with'][0]['name']);
        $this->assertSame(['Coming'], array_column((new ArtDirectory)->artist($ben->code)['shows']['current'], 'title'));
        $this->get('/local-artists/'.$ann->code)->assertInertia(fn (Assert $page) => $page->has('shows.current', 3)->has('shows.past', 1));

        $show = ArtShow::where('title', 'Over')->firstOrFail();
        $this->get(route('arts.shows.edit', $show))->assertOk();
        $this->get(route('arts.shows.create', ['artist' => $ann->id]))->assertInertia(fn (Assert $page) => $page->where('artistIds', [$ann->id]));
        $this->delete(route('arts.shows.destroy', $show))->assertRedirect(route('arts.shows.index'));
        $this->assertSame([], (new ArtDirectory)->artist($ann->code)['shows']['past']);
    }

    public function test_a_show_needs_an_artist_sensible_dates_and_a_web_address(): void
    {
        $this->actingAs($this->user('editor'));

        $this->post(route('arts.shows.store'), ['title' => 'A', 'venue' => 'B', 'artist_ids' => []])->assertSessionHasErrors('artist_ids');
        $this->post(route('arts.shows.store'), ['title' => 'A', 'venue' => 'B', 'artist_ids' => [$this->artist()->id], 'starts_on' => '2027-05-02', 'ends_on' => '2027-05-01', 'url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors(['ends_on', 'url']);
        // An end date alone is fine.
        $this->post(route('arts.shows.store'), ['title' => 'A', 'venue' => 'B', 'artist_ids' => [$this->artist()->id], 'ends_on' => '2027-05-01'])
            ->assertSessionHasNoErrors();
    }

    public function test_an_artists_show_and_later_changes_wait_for_approval(): void
    {
        Notification::fake();
        $user = $this->user('artist');
        $artist = $this->artist($user);
        $editor = $this->user('editor');
        $public = fn () => array_column((new ArtDirectory)->artist($artist->code)['shows']['current'], 'title');
        $values = ['title' => 'Desert light', 'venue' => 'A gallery', 'town' => 'Hesperia'];

        $this->actingAs($user)->post(route('artist-page.shows.store'), $values)->assertSessionHasNoErrors();
        $show = ArtShow::firstOrFail();
        $this->assertSame(ArtShow::WAITING, $show->status);
        $this->assertSame([], $public());
        Notification::assertSentToTimes($editor, ArtWaitingForReview::class, 1);
        $this->post(route('arts.shows.approve', $show))->assertForbidden();

        $this->actingAs($editor);
        $this->get(route('arts.changes.index'))->assertInertia(fn (Assert $page) => $page->has('shows', 1)->where('shows.0.new', true));
        $this->post(route('arts.shows.decline', $show), ['note' => 'Which days?']);
        $this->assertSame(ArtShow::DECLINED, $show->fresh()->status);
        $this->assertSame([], $public());
        Notification::assertSentTo($user, ArtReviewed::class, fn (ArtReviewed $mail) => $mail->result === ArtReviewed::SHOW_DECLINED && $mail->note === 'Which days?');
        $this->actingAs($user)->get(route('artist-page.edit'))->assertInertia(fn (Assert $page) => $page->where('shows.0.note', 'Which days?'));

        // Corrected and sent again, then approved.
        $this->put(route('artist-page.shows.update', $show), $values + ['starts_on' => '2027-05-01'])->assertSessionHasNoErrors();
        $this->assertSame(ArtShow::WAITING, $show->fresh()->status);
        $this->actingAs($editor)->post(route('arts.shows.approve', $show))->assertSessionHasNoErrors();
        $this->assertSame(['Desert light'], $public());
        $this->post(route('arts.shows.approve', $show))->assertNotFound();

        // A change to a published show leaves it up as it was until approved.
        $this->actingAs($user)->put(route('artist-page.shows.update', $show), ['title' => 'Desert night'] + $values + ['starts_on' => '2027-05-01']);
        $this->assertSame(['title' => 'Desert night'], $show->fresh()->proposed);
        $this->assertSame(['Desert light'], $public());
        $this->actingAs($editor);
        $this->get(route('arts.changes.index'))->assertInertia(
            fn (Assert $page) => $page->where('shows.0.new', false)->where('shows.0.fields.0.before', 'Desert light')->where('shows.0.fields.0.after', 'Desert night'),
        );
        $this->post(route('arts.shows.approve', $show))->assertSessionHasNoErrors();
        $this->assertSame(['Desert night'], $public());

        // A declined change leaves the published show alone.
        $this->actingAs($user)->put(route('artist-page.shows.update', $show), ['title' => 'No'] + $values);
        $this->actingAs($editor)->post(route('arts.shows.decline', $show));
        $this->assertSame(['Desert night'], $public());

        $this->actingAs($user)->delete(route('artist-page.shows.destroy', $show))->assertSessionHasNoErrors();
        $this->assertSame(0, ArtShow::count());
    }

    public function test_an_artist_cannot_change_a_show_that_is_not_theirs_alone(): void
    {
        $user = $this->user('artist');
        $artist = $this->artist($user);
        $other = $this->artist();
        $shared = ArtShow::create(['title' => 'Both', 'venue' => 'V']);
        $shared->artists()->attach([$artist->id, $other->id]);
        $theirs = ArtShow::create(['title' => 'Theirs', 'venue' => 'V']);
        $theirs->artists()->attach($other);

        $this->actingAs($user);
        foreach ([$shared, $theirs] as $show) {
            $this->put(route('artist-page.shows.update', $show), ['title' => 'Mine', 'venue' => 'V'])->assertNotFound();
            $this->delete(route('artist-page.shows.destroy', $show))->assertNotFound();
        }
        $this->assertSame(['Both', 'Theirs'], ArtShow::orderBy('id')->pluck('title')->all());
        $this->get(route('artist-page.edit'))->assertInertia(fn (Assert $page) => $page->has('shows', 1)->where('shows.0.shared', true));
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
