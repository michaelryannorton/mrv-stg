<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\PageRedirect;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Support\Content\PageAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Pages made in the editor, at addresses their makers chose (plan: logs/2026 1201 1923 Plan Page Editing Step 3b New Pages.md). */
class MadePagesTest extends TestCase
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
    }

    private function make(string $title, string $address, string $copy = ''): TestResponse
    {
        return $this->actingAs($this->editor)->post(route('content.pages.store'), ['title' => $title, 'address' => $address, 'copy' => $copy]);
    }

    private function publishNow(Page $page): void
    {
        $versions = app(PageVersions::class);
        $versions->publish($page, $this->editor, $versions->draft($page)->token());
    }

    public function test_a_page_is_made_from_nothing_as_a_draft_that_visitors_do_not_see(): void
    {
        $this->make('Hiking', 'Hiking/')->assertRedirect()->assertSessionHasNoErrors();

        $page = Page::where('path', 'hiking')->firstOrFail();
        $this->assertTrue($page->made);
        $this->assertSame($this->editor->id, $page->created_by);
        $draft = app(PageVersions::class)->draft($page);
        $this->assertSame('Hiking', $draft->title);
        $this->assertSame('SectionHeading', $draft->data['content'][0]['type']);

        // Not published: the address is a plain 404, and so is the same address after logging out.
        $this->get('/hiking')->assertNotFound();
    }

    public function test_after_making_the_editor_opens_at_the_page_number_not_the_address(): void
    {
        $response = $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();

        $response->assertRedirect(route('content.pages.edit', $page->id));
        $this->assertStringContainsString("/content/pages/{$page->id}/edit", $response->headers->get('Location'));
        $this->actingAs($this->editor)->get(route('content.pages.edit', $page->id))
            ->assertInertia(fn (Assert $p) => $p->component('content/pages/editor')
                ->where('page.address', '/hiking')->where('page.made', true)->where('content.title', 'Hiking'));
    }

    public function test_a_page_can_start_as_a_copy_of_another_page(): void
    {
        $this->make('Hiking', 'hiking', 'activities')->assertRedirect();

        $page = Page::where('path', 'hiking')->firstOrFail();
        $draft = app(PageVersions::class)->draft($page);
        $this->assertSame('Hiking', $draft->title);
        $this->assertGreaterThan(1, count($draft->data['content']));
        // The built-in page it was copied from is untouched.
        $this->assertSame(0, Page::where('path', 'activities')->count());
    }

    public function test_a_published_page_is_shown_at_its_address_and_a_draft_edit_is_not(): void
    {
        $this->make('Hiking', 'activities/hiking');
        $page = Page::where('path', 'activities/hiking')->firstOrFail();
        $this->publishNow($page);

        $this->get('/activities/hiking')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('content/show')->where('title', 'Hiking')->where('nav', 'page-'.$page->id));

        // A later draft is not shown until it is published.
        $versions = app(PageVersions::class);
        $versions->save($page, ['title' => 'Hiking, changed', 'data' => ['content' => []]], $this->editor, null);
        $this->get('/activities/hiking')->assertInertia(fn (Assert $p) => $p->where('title', 'Hiking'));
    }

    public function test_taking_a_made_page_offline_makes_its_address_a_404_and_keeps_its_history(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $this->publishNow($page);
        $this->get('/hiking')->assertOk();

        $this->actingAs($this->editor)->postJson(route('content.pages.built-in', $page->id))->assertOk();

        $this->get('/hiking')->assertNotFound();
        $this->assertSame(1, $page->versions()->count());
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function addresses(): array
    {
        return [
            'one part' => ['hiking', true],
            'three parts' => ['visit/mojave/narrows', true],
            'hyphens and digits' => ['route-66-guide', true],
            'empty' => ['', false],
            'four parts' => ['a/b/c/d', false],
            'upper case is lowered, so it is fine' => ['Hiking', true],
            'a space' => ['my page', false],
            'an underscore' => ['my_page', false],
            'a dot' => ['page.html', false],
            'a double hyphen' => ['my--page', false],
            'an edge hyphen' => ['-page', false],
            'an empty part' => ['a//b', false],
            'too long' => [str_repeat('a', 81), false],
            'exactly 80' => [str_repeat('a', 80), true],
            'register: no route, and kept out of the pages' => ['register', false],
            'a part of the admin area that has no page yet' => ['admin/anything', false],
            'the data endpoints' => ['data/v1/anything', false],
            'under a built-in page' => ['activities/hiking', true],
            'a page the code serves' => ['overview', false],
            'a page the code serves, with a different method' => ['submit-event', false],
            'a pattern route' => ['route-66/anything', false],
            'a sign-in address' => ['login', false],
            'the admin area' => ['admin/pages', false],
            'a public folder' => ['storage/page', false],
            'the build folder' => ['build', false],
            'route66 folder' => ['route66/photo', false],
            'a folder served from public/' => ['zip', false],
            'infrastructure' => ['up', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_address_rules(string $typed, bool $allowed): void
    {
        $problem = PageAddress::problem(PageAddress::normalize($typed));

        $allowed ? $this->assertNull($problem, (string) $problem) : $this->assertNotNull($problem);
    }

    public function test_an_address_the_code_answers_is_refused_when_making_a_page(): void
    {
        $this->make('Mine', 'overview')->assertSessionHasErrors('address');
        $this->assertSame(0, Page::count());
    }

    public function test_two_pages_cannot_share_an_address(): void
    {
        $this->make('One', 'hiking')->assertSessionHasNoErrors();
        $this->make('Two', 'hiking')->assertSessionHasErrors('address');
        $this->assertSame(1, Page::count());
    }

    public function test_an_unknown_address_and_register_stay_a_404_that_starts_no_session(): void
    {
        $this->make('Hiking', 'hiking');
        $this->app['auth']->forgetGuards();
        DB::table('sessions')->delete();

        foreach (['/register', '/no-such-page', '/hiking', '/wp-login.php'] as $address) {
            $response = $this->get($address);
            $response->assertNotFound();
            $this->assertSame([], $response->headers->getCookies(), "{$address} set a cookie");
        }
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_renaming_a_page_keeps_the_old_address_as_a_permanent_redirect(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $this->publishNow($page);

        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'trails'])->assertSessionHasNoErrors();

        $this->assertSame('trails', $page->refresh()->path);
        $this->get('/trails')->assertOk();
        $this->get('/hiking?x=1')->assertStatus(301)->assertRedirect('/trails?x=1');
        // The editor's own address did not change.
        $this->actingAs($this->editor)->get(route('content.pages.edit', $page->id))->assertOk();
    }

    public function test_a_redirect_does_not_start_a_session_either(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'trails']);
        $this->app['auth']->forgetGuards();

        $response = $this->get('/hiking');
        $response->assertStatus(301);
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_the_earlier_address_of_a_page_cannot_be_taken_by_another_page_but_its_own_page_can_go_back_to_it(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'trails']);

        $this->make('Other', 'hiking')->assertSessionHasErrors('address');

        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'hiking'])->assertSessionHasNoErrors();
        $this->assertSame('hiking', $page->refresh()->path);
        // Back at hiking: no loop, and trails is now the earlier address.
        $this->assertSame(['trails'], PageRedirect::pluck('from_path')->all());
    }

    public function test_a_rename_to_a_refused_address_changes_nothing(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();

        $this->actingAs($this->editor)->put(route('content.pages.address', $page->id), ['address' => 'overview'])->assertSessionHasErrors('address');

        $this->assertSame('hiking', $page->refresh()->path);
        $this->assertSame(0, PageRedirect::count());
    }

    public function test_a_built_in_page_cannot_be_renamed(): void
    {
        $this->actingAs($this->editor)->put(route('content.pages.address', 'activities'), ['address' => 'fun'])->assertNotFound();
    }

    public function test_the_index_lists_built_in_and_made_pages_and_the_pages_that_can_be_copied(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();

        $this->actingAs($this->editor)->get(route('content.pages.index'))->assertInertia(fn (Assert $p) => $p
            ->component('content/pages/index')
            ->has('pages', 4)
            ->where('pages.3.key', (string) $page->id)->where('pages.3.made', true)->where('pages.3.address', '/hiking')
            ->has('copyable', 4));
    }

    public function test_a_made_page_is_listed_under_the_title_it_was_last_saved_with(): void
    {
        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $token = app(PageVersions::class)->draft($page)->token();

        $this->actingAs($this->editor)->call('PUT', route('content.pages.save', $page->id), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['title' => 'Trails', 'description' => '', 'data' => ['content' => []], 'token' => $token]))->assertOk();

        $this->assertSame('Trails', $page->refresh()->name);
    }

    public function test_only_administrators_and_editors_can_make_or_rename_a_page(): void
    {
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->post(route('content.pages.store'), ['title' => 'X', 'address' => 'x'])->assertForbidden();
        $this->assertSame(0, Page::count());

        $this->make('Hiking', 'hiking');
        $page = Page::firstOrFail();
        $this->actingAs($visitor)->put(route('content.pages.address', $page->id), ['address' => 'y'])->assertForbidden();
        $this->assertSame('hiking', $page->refresh()->path);
    }

    public function test_the_gate_still_sends_a_signed_out_visitor_to_login_for_a_live_made_page_and_404_for_an_unknown_one(): void
    {
        $this->make('Hiking', 'hiking');
        $this->publishNow(Page::firstOrFail());
        config(['app.invite_only' => true]);
        $this->app['auth']->forgetGuards();

        $this->get('/hiking')->assertRedirect(route('login'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/no-such-page')->assertNotFound();
    }

    public function test_the_check_command_lists_a_made_page_that_a_later_route_now_answers(): void
    {
        $this->make('Hiking', 'hiking');
        $this->artisan('pages:check-addresses')->expectsOutputToContain('No made page')->assertExitCode(0);

        // As if a route for /hiking were added to the code later.
        Route::get('hiking', fn () => 'coded')->name('later.hiking');
        $this->artisan('pages:check-addresses')->expectsOutputToContain('/hiking is answered by the code')->assertExitCode(1);
    }

    public function test_a_wrong_method_is_a_404_at_an_address_with_no_route_and_a_405_where_a_route_exists(): void
    {
        $this->make('Hiking', 'hiking');
        $this->publishNow(Page::firstOrFail());

        $this->post('/register')->assertNotFound();
        $this->post('/hiking')->assertNotFound();
        $this->post('/overview')->assertStatus(405);
    }
}
