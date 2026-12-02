<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Services\Content\SiteMenu;
use App\Support\Content\ContentException;
use App\Support\Content\MenuData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The header menu an administrator or editor saves (logs/2026 1201 2005 Page Editing Step 3 Header Menu Built.md). */
class SiteMenuTest extends TestCase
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

    private function item(string $id, string $label, array $more = []): array
    {
        return $more + ['id' => $id, 'kind' => 'page', 'page' => 'overview', 'label' => $label, 'hidden' => false];
    }

    private function save(array $items)
    {
        return $this->actingAs($this->editor)->call('PUT', route('content.menu.save'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode(['items' => $items]));
    }

    private function madePage(string $path, bool $live): Page
    {
        $page = Page::create(['path' => $path, 'name' => 'Made', 'made' => true]);
        $versions = app(PageVersions::class);
        $versions->save($page, ['title' => 'Made', 'data' => ['content' => []]], $this->editor, null);
        if ($live) {
            $versions->publish($page, $this->editor, $versions->draft($page)->token());
        }

        return $page;
    }

    public function test_with_no_menu_saved_the_public_pages_are_given_none(): void
    {
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu', null));
    }

    public function test_a_saved_menu_is_given_to_every_public_page_with_hidden_items_and_empty_groups_left_out(): void
    {
        $this->save([
            $this->item('a', 'Overview'),
            $this->item('b', 'Hidden', ['hidden' => true]),
            ['id' => 'g', 'kind' => 'group', 'label' => 'More', 'hidden' => false, 'children' => [
                $this->item('c', 'Climate', ['page' => 'climate']),
                $this->item('d', 'Gone', ['hidden' => true]),
            ]],
            ['id' => 'e', 'kind' => 'group', 'label' => 'Empty', 'hidden' => false, 'children' => [$this->item('f', 'Hidden too', ['hidden' => true])]],
            ['id' => 'l', 'kind' => 'link', 'label' => 'Out', 'url' => 'https://example.org/x', 'hidden' => false],
        ])->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu', [
            ['id' => 'a', 'kind' => 'page', 'page' => 'overview', 'label' => 'Overview'],
            ['id' => 'g', 'kind' => 'group', 'label' => 'More', 'children' => [
                ['id' => 'c', 'kind' => 'page', 'page' => 'climate', 'label' => 'Climate'],
            ]],
            ['id' => 'l', 'kind' => 'link', 'href' => 'https://example.org/x', 'label' => 'Out'],
        ]));
    }

    public function test_a_made_page_is_in_the_menu_only_while_it_has_a_live_version_and_at_its_present_address(): void
    {
        $page = $this->madePage('hiking', live: false);
        $made = ['id' => 'm', 'kind' => 'made', 'page' => $page->id, 'label' => 'Hiking', 'hidden' => false];
        $this->save([$this->item('a', 'Overview'), $made])->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->has('site_menu', 1));

        $versions = app(PageVersions::class);
        $versions->publish($page, $this->editor, $versions->draft($page)->token());
        SiteMenu::forget();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p
            ->has('site_menu', 2)->where('site_menu.1', ['id' => 'page-'.$page->id, 'kind' => 'link', 'href' => '/hiking', 'label' => 'Hiking']));

        // A rename through the editor is followed within the request that makes it.
        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'trails']);
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu.1.href', '/trails'));

        // So is taking it offline.
        $this->actingAs($this->editor)->postJson(route('content.pages.built-in', $page->id))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->has('site_menu', 1));
    }

    public function test_a_made_page_highlights_its_own_menu_entry(): void
    {
        $page = $this->madePage('hiking', live: true);

        $this->get('/hiking')->assertInertia(fn (Assert $p) => $p->where('nav', 'page-'.$page->id));
    }

    public function test_the_menu_is_kept_for_a_minute_and_forgotten_when_it_is_saved_or_reset(): void
    {
        $this->save([$this->item('a', 'One')])->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu.0.label', 'One'));

        $this->save([$this->item('a', 'Two')])->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu.0.label', 'Two'));

        $this->actingAs($this->editor)->deleteJson(route('content.menu.reset'))->assertOk();
        $this->assertSame(0, SiteSetting::count());
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_menu', null));
    }

    public function test_the_screen_gets_the_saved_menu_who_saved_it_and_the_pages_made(): void
    {
        $page = $this->madePage('hiking', live: false);
        $this->save([$this->item('a', 'Overview')]);

        $this->actingAs($this->editor)->get(route('content.menu.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('content/menu')
            ->where('menu.items.0.label', 'Overview')->where('saved.by', 'Ed Itor')
            ->where('madePages', [['id' => $page->id, 'name' => 'Made', 'address' => '/hiking', 'live' => false]]));
    }

    /** @return array<string, array{0: mixed}> */
    public static function badMenus(): array
    {
        $ok = ['id' => 'a', 'kind' => 'page', 'page' => 'overview', 'label' => 'Overview', 'hidden' => false];

        return [
            'not a menu' => ['nope'],
            'no items' => [['items' => []]],
            'an object for the list' => [['items' => ['x' => $ok]]],
            'too many across the top' => [['items' => array_map(fn ($n) => ['id' => "i$n"] + $ok, range(1, 13))]],
            'a repeated id' => [['items' => [$ok, $ok]]],
            'a bad id' => [['items' => [['id' => 'a b'] + $ok]]],
            'an empty label' => [['items' => [['label' => '  '] + $ok]]],
            'a long label' => [['items' => [['label' => str_repeat('x', 41)] + $ok]]],
            'an unknown kind' => [['items' => [['kind' => 'script'] + $ok]]],
            'a page the code does not serve' => [['items' => [['page' => 'nope'] + $ok]]],
            'a made page that does not exist' => [['items' => [['kind' => 'made', 'page' => 99] + $ok]]],
            'a made page number as text' => [['items' => [['kind' => 'made', 'page' => '1'] + $ok]]],
            'a javascript link' => [['items' => [['kind' => 'link', 'url' => 'javascript:alert(1)'] + $ok]]],
            'an http link' => [['items' => [['kind' => 'link', 'url' => 'http://example.org'] + $ok]]],
            'a protocol-relative link' => [['items' => [['kind' => 'link', 'url' => '//example.org'] + $ok]]],
            'a link with a space' => [['items' => [['kind' => 'link', 'url' => '/a b'] + $ok]]],
            'a link with a login in it' => [['items' => [['kind' => 'link', 'url' => 'https://a@example.org/'] + $ok]]],
            'a group in a group' => [['items' => [['id' => 'g', 'kind' => 'group', 'label' => 'G', 'hidden' => false, 'children' => [
                ['id' => 'h', 'kind' => 'group', 'label' => 'H', 'hidden' => false, 'children' => []],
            ]]]]],
            'a group of too many' => [['items' => [['id' => 'g', 'kind' => 'group', 'label' => 'G', 'hidden' => false,
                'children' => array_map(fn ($n) => ['id' => "c$n"] + $ok, range(1, 16))]]]],
        ];
    }

    #[DataProvider('badMenus')]
    public function test_a_menu_that_is_not_valid_is_refused_and_nothing_is_saved(mixed $menu): void
    {
        $this->expectException(ContentException::class);

        try {
            MenuData::check($menu);
        } finally {
            $this->assertSame(0, SiteSetting::count());
        }
    }

    public function test_the_save_answers_422_with_a_message_for_a_bad_menu(): void
    {
        $this->save([$this->item('a', '')])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'label'));
        $this->assertSame(0, SiteSetting::count());
    }

    public function test_good_links_are_kept(): void
    {
        $menu = MenuData::check(['items' => [
            ['id' => 'a', 'kind' => 'link', 'label' => 'Here', 'url' => '/hiking?x=1#top', 'hidden' => false],
            ['id' => 'b', 'kind' => 'link', 'label' => 'There', 'url' => 'https://example.org/a/b?c=d', 'hidden' => false],
        ]]);

        $this->assertSame(['/hiking?x=1#top', 'https://example.org/a/b?c=d'], array_column($menu['items'], 'url'));
    }

    public function test_only_administrators_and_editors_can_see_or_change_the_menu(): void
    {
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->get(route('content.menu.edit'))->assertForbidden();
        $this->actingAs($visitor)->putJson(route('content.menu.save'), ['items' => [$this->item('a', 'X')]])->assertForbidden();
        $this->actingAs($visitor)->deleteJson(route('content.menu.reset'))->assertForbidden();
        $this->assertSame(0, SiteSetting::count());
    }

    public function test_a_signed_out_visitor_is_sent_to_login_for_the_menu_screen(): void
    {
        $this->get(route('content.menu.edit'))->assertRedirect(route('login'));
        $this->put(route('content.menu.save'), ['items' => []])->assertRedirect(route('login'));
    }
}
