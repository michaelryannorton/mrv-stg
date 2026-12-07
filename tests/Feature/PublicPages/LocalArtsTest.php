<?php

namespace Tests\Feature\PublicPages;

use App\Models\User;
use App\Support\ArtDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The Local Arts pages: the four addresses, the data files behind them, and the rule that a picture which is not
 * approved, or a withheld record, is sent only while the site is private.
 */
class LocalArtsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function data(string $name): array
    {
        return json_decode(file_get_contents(resource_path("data/public-art/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    private function aWorkWithAnUnapprovedPicture(): string
    {
        foreach ($this->data('artworks') as $artwork) {
            if ($artwork['pictures'] !== [] && ! $artwork['pictures'][0]['approved']) {
                return $artwork['code'];
            }
        }
        $this->fail('The data has no artwork with an unapproved picture.');
    }

    public function test_the_four_pages_render_for_a_signed_in_user_while_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);
        $this->actingAs(User::factory()->create());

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

        foreach (['/public-art/'.$this->data('artworks')[0]['code'], '/local-artists', '/local-artists/'.$this->data('artists')[0]['code']] as $path) {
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

    public function test_every_link_between_artworks_and_artists_goes_both_ways(): void
    {
        $works = array_column($this->data('artworks'), null, 'code');
        $artists = array_column($this->data('artists'), null, 'code');

        foreach ($works as $code => $work) {
            foreach ($work['artists'] as $artist) {
                $this->assertContains($code, $artists[$artist]['works'] ?? [], "{$code} names {$artist}, who does not list it.");
            }
        }
        foreach ($artists as $code => $artist) {
            foreach ($artist['works'] as $work) {
                $this->assertContains($code, $works[$work]['artists'] ?? [], "{$code} lists {$work}, which does not name them.");
            }
        }
    }

    public function test_unapproved_pictures_are_sent_only_while_the_site_is_private(): void
    {
        $code = $this->aWorkWithAnUnapprovedPicture();

        config(['app.invite_only' => true]);
        $this->assertNotSame([], (new ArtDirectory)->artwork($code)['artwork']['pictures']);

        config(['app.invite_only' => false]);
        $public = new ArtDirectory;
        $this->assertFalse($public->isPrivate());
        foreach ($public->artworkCards() as $card) {
            $this->assertTrue($card['picture'] === null || $card['picture']['approved'], "{$card['code']} sends an unapproved picture.");
        }
        foreach ($this->data('artworks') as $work) {
            foreach ($public->artwork($work['code'])['artwork']['pictures'] as $picture) {
                $this->assertTrue($picture['approved'], "{$work['code']} sends an unapproved picture.");
            }
        }

        $this->get('/public-art/'.$code)->assertOk()->assertInertia(fn (Assert $page) => $page->has('artwork.pictures', 0));
    }

    public function test_a_withheld_record_disappears_when_the_site_is_public(): void
    {
        $artist = $this->data('artists')[0];
        $withheld = ['artworks' => [$artist['works'][0]], 'artists' => [$artist['code']]];

        $directory = new class($withheld) extends ArtDirectory
        {
            public function __construct(private array $list) {}

            protected function read(string $name): array
            {
                return $name === 'withheld' ? $this->list : parent::read($name);
            }
        };

        config(['app.invite_only' => false]);
        $this->assertNull($directory->artist($artist['code']));
        $this->assertNull($directory->artwork($artist['works'][0]));
        $this->assertNotContains($artist['code'], array_column($directory->artistCards(), 'code'));
        $this->assertNotContains($artist['works'][0], array_column($directory->artworkCards(), 'code'));
    }

    public function test_the_withheld_list_names_only_records_that_exist(): void
    {
        $withheld = $this->data('withheld');

        foreach (['artworks', 'artists'] as $kind) {
            $this->assertSame([], array_diff($withheld[$kind], array_column($this->data($kind), 'code')));
        }
    }
}
