<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Support\Content\ContentException;
use App\Support\Content\FooterData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The footer an administrator or editor saves (logs/2026 1201 2011 Page Editing Step 3 Footer Built.md). */
class SiteFooterTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        $this->travelTo('2026-12-01 12:00:00');
        Role::findOrCreate('editor');
        $this->editor = User::factory()->create(['name' => 'Ed Itor']);
        $this->editor->assignRole('editor');
        Cache::flush();
    }

    /** @return array<string, mixed> */
    private function footer(array $more = []): array
    {
        return $more + [
            'tagline' => 'Our valley.',
            'social' => [['name' => 'YouTube', 'url' => 'https://example.org/yt'], ['name' => 'X', 'url' => '']],
            'explore' => ['heading' => 'Go to', 'items' => [
                ['id' => 'a', 'kind' => 'page', 'page' => 'overview', 'label' => 'Overview', 'hidden' => false],
                ['id' => 'b', 'kind' => 'page', 'page' => 'data', 'label' => 'Data', 'hidden' => true],
                ['id' => 'c', 'kind' => 'link', 'url' => '/hiking', 'label' => 'Hiking', 'hidden' => false],
            ]],
            'subscribe' => ['show' => true, 'heading' => 'Subscribe', 'text' => 'News.'],
        ];
    }

    private function save(array $footer)
    {
        return $this->actingAs($this->editor)->call('PUT', route('content.footer.save'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($footer));
    }

    public function test_with_no_footer_saved_the_public_pages_are_given_none(): void
    {
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer', null));
    }

    public function test_a_saved_footer_is_given_to_the_public_pages_without_hidden_links_or_empty_icons(): void
    {
        $this->save($this->footer())->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer', [
            'tagline' => 'Our valley.',
            'social' => [['name' => 'YouTube', 'url' => 'https://example.org/yt']],
            'explore' => ['heading' => 'Go to', 'items' => [
                ['id' => 'a', 'kind' => 'page', 'page' => 'overview', 'label' => 'Overview'],
                ['id' => 'c', 'kind' => 'link', 'href' => '/hiking', 'label' => 'Hiking'],
            ]],
            'subscribe' => ['show' => true, 'heading' => 'Subscribe', 'text' => 'News.'],
        ]));
    }

    public function test_a_made_page_in_the_footer_follows_its_address_and_whether_it_is_live(): void
    {
        $page = Page::create(['path' => 'hiking', 'name' => 'Made', 'made' => true]);
        $versions = app(PageVersions::class);
        $versions->save($page, ['title' => 'Made', 'data' => ['content' => []]], $this->editor, null);
        $footer = $this->footer();
        $footer['explore']['items'] = [['id' => 'm', 'kind' => 'made', 'page' => $page->id, 'label' => 'Hiking', 'hidden' => false]];
        $this->save($footer)->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer.explore.items', []));

        $versions->publish($page, $this->editor, $versions->draft($page)->token());
        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'trails']);
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer.explore.items.0.href', '/trails'));
    }

    public function test_the_footer_is_kept_for_a_minute_and_forgotten_when_saved_or_reset(): void
    {
        $this->save($this->footer(['tagline' => 'One']))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer.tagline', 'One'));

        $this->save($this->footer(['tagline' => 'Two']))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer.tagline', 'Two'));

        $this->actingAs($this->editor)->deleteJson(route('content.footer.reset'))->assertOk();
        $this->assertSame(0, SiteSetting::count());
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_footer', null));
    }

    public function test_the_footer_and_the_header_menu_are_saved_separately(): void
    {
        $this->save($this->footer())->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu', null)->has('site_footer'));
        $this->assertSame(['footer'], SiteSetting::pluck('key')->all());
    }

    public function test_the_screen_gets_the_saved_footer_the_networks_and_the_pages_made(): void
    {
        $this->save($this->footer());

        $this->actingAs($this->editor)->get(route('content.footer.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('content/footer')
            ->where('footer.tagline', 'Our valley.')->where('saved.by', 'Ed Itor')
            ->has('networks', 9)->where('networks.0', 'Instagram')->where('madePages', []));
    }

    /** @return array<string, array{0: callable(array): array}> */
    public static function badFooters(): array
    {
        return [
            'a long tagline' => [fn ($f) => ['tagline' => str_repeat('x', 201)] + $f],
            'a network the footer does not have' => [fn ($f) => ['social' => [['name' => 'MySpace', 'url' => '']]] + $f],
            'a repeated network' => [fn ($f) => ['social' => [['name' => 'X', 'url' => ''], ['name' => 'X', 'url' => '']]] + $f],
            'an http address' => [fn ($f) => ['social' => [['name' => 'X', 'url' => 'http://example.org']]] + $f],
            'a javascript address' => [fn ($f) => ['social' => [['name' => 'X', 'url' => 'javascript:alert(1)']]] + $f],
            'an address on this site (icons are for other sites)' => [fn ($f) => ['social' => [['name' => 'X', 'url' => '/x']]] + $f],
            'no heading for the list' => [function ($f) {
                $f['explore']['heading'] = ' ';

                return $f;
            }],
            'no items' => [function ($f) {
                $f['explore']['items'] = [];

                return $f;
            }],
            'a group in the list' => [function ($f) {
                $f['explore']['items'] = [['id' => 'g', 'kind' => 'group', 'label' => 'G', 'hidden' => false, 'children' => []]];

                return $f;
            }],
            'more than 24 items' => [function ($f) {
                $f['explore']['items'] = array_map(fn ($n) => ['id' => "i$n", 'kind' => 'link', 'url' => '/x', 'label' => 'X', 'hidden' => false], range(1, 25));

                return $f;
            }],
            'a repeated item id' => [function ($f) {
                $f['explore']['items'][1]['id'] = 'a';

                return $f;
            }],
            'a long subscribe heading' => [function ($f) {
                $f['subscribe']['heading'] = str_repeat('x', 41);

                return $f;
            }],
            'a long subscribe line' => [function ($f) {
                $f['subscribe']['text'] = str_repeat('x', 201);

                return $f;
            }],
            'not a footer' => [fn ($f) => []],
        ];
    }

    #[DataProvider('badFooters')]
    public function test_a_footer_that_is_not_valid_is_refused_and_nothing_is_saved(callable $make): void
    {
        $this->expectException(ContentException::class);

        try {
            FooterData::check($make($this->footer()));
        } finally {
            $this->assertSame(0, SiteSetting::count());
        }
    }

    public function test_the_save_answers_422_with_a_message_for_a_bad_footer(): void
    {
        $this->save($this->footer(['tagline' => str_repeat('x', 201)]))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'tagline'));
        $this->assertSame(0, SiteSetting::count());
    }

    public function test_an_empty_tagline_and_text_are_allowed_and_text_is_trimmed(): void
    {
        $footer = FooterData::check($this->footer(['tagline' => '  ']) + []);

        $this->assertSame('', $footer['tagline']);
        $this->assertSame('News.', FooterData::check($this->footer())['subscribe']['text']);
    }

    public function test_only_administrators_and_editors_can_see_or_change_the_footer(): void
    {
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->get(route('content.footer.edit'))->assertForbidden();
        $this->actingAs($visitor)->putJson(route('content.footer.save'), $this->footer())->assertForbidden();
        $this->actingAs($visitor)->deleteJson(route('content.footer.reset'))->assertForbidden();
        $this->assertSame(0, SiteSetting::count());
        $this->post('/logout');
        $this->get(route('content.footer.edit'))->assertRedirect(route('login'));
    }
}
