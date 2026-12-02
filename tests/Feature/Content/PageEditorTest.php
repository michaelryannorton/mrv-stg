<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Support\Content\EditablePages;
use App\Support\Content\PageData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PageEditorTest extends TestCase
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
        $this->actingAs($this->editor);
    }

    /** Sends JSON as the editor does, so that empty and padded texts arrive as typed. */
    private function send(string $method, string $name, array $body = [])
    {
        return $this->call($method, route($name, 'geocaching'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
    }

    private function content(string $words): array
    {
        return ['title' => $words, 'description' => '', 'data' => ['content' => [
            ['type' => 'SectionHeading', 'props' => ['id' => 'h', 'title' => $words, 'intro' => '']],
        ]]];
    }

    private function save(string $words, ?string $token = null)
    {
        return $this->send('PUT', 'content.pages.save', $this->content($words) + ['token' => $token]);
    }

    private function publish(string $words, array $more = [])
    {
        $token = $this->save($words, $this->token())->json('state.token');

        return $this->send('POST', 'content.pages.publish', ['token' => $token] + $more);
    }

    private function token(): ?string
    {
        $page = Page::first();

        return $page ? (new PageVersions)->draft($page)?->token() : null;
    }

    private function assertPublicShows(string $component, ?string $title = null): void
    {
        $this->get('/activities/geocaching')->assertOk()->assertInertia(fn (Assert $page) => $title === null
            ? $page->component($component)
            : $page->component($component)->where('title', $title)->where('nav', 'geocaching'));
    }

    public function test_each_starting_copy_is_a_page_that_could_be_published_as_it_is(): void
    {
        foreach (array_keys(EditablePages::all()) as $key) {
            $content = EditablePages::startingContent($key);
            $checked = PageData::check($content['data']);

            $this->assertNotSame('', $content['title']);
            $this->assertCount(count($content['data']['content']), PageData::prepare($checked)['content']);
        }
    }

    public function test_the_editor_opens_with_the_starting_copy_and_creates_nothing(): void
    {
        $this->get(route('content.pages.edit', 'geocaching'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('content/pages/editor')
            ->where('content.title', 'Geocaching')
            ->has('content.data.content', 7)
            ->where('state.token', null));
        $this->get(route('content.pages.index'))->assertInertia(fn (Assert $page) => $page->has('pages', 3)->where('pages.0.live', null));
        $this->assertSame(0, Page::count());
    }

    public function test_an_unknown_page_is_not_found(): void
    {
        $this->get(route('content.pages.edit', 'nothing'))->assertNotFound();
    }

    public function test_saving_keeps_empty_and_padded_text_and_changes_nothing_a_visitor_sees(): void
    {
        $this->save(' Padded ')->assertOk()->assertJsonPath('state.live', null);

        $draft = (new PageVersions)->draft(Page::sole());
        $this->assertSame('', $draft->data['content'][0]['props']['intro']);
        $this->assertSame(' Padded ', $draft->data['content'][0]['props']['title']);
        $this->assertPublicShows('activities/geocaching');
    }

    public function test_a_stale_or_bad_save_is_refused_with_a_message(): void
    {
        $this->save('one')->assertOk();
        $this->save('two')->assertStatus(409)->assertJsonPath('message', fn (string $message) => str_contains($message, 'Reload'));
        $this->send('PUT', 'content.pages.save', ['title' => '', 'data' => ['content' => []], 'token' => $this->token()])->assertStatus(422);
    }

    public function test_publishing_replaces_the_built_in_page_and_going_back_restores_it(): void
    {
        $this->publish('Edited')->assertOk()->assertJsonPath('state.live.by', 'Ed Itor')->assertJsonPath('state.live.at', 'Dec 1, 2026 4:00 AM PST');
        $this->assertPublicShows('content/show', 'Edited');

        $this->send('POST', 'content.pages.built-in')->assertOk()->assertJsonPath('state.live', null);
        $this->assertPublicShows('activities/geocaching');
    }

    public function test_a_publish_can_be_scheduled_in_pacific_time_and_cancelled(): void
    {
        $this->publish('Later', ['at' => '2026-12-01T05:00'])->assertOk()->assertJsonPath('state.scheduled.at', 'Dec 1, 2026 5:00 AM PST');
        $this->assertPublicShows('activities/geocaching');

        $this->send('POST', 'content.pages.unschedule')->assertOk()->assertJsonPath('state.scheduled', null);
        $this->publish('Later', ['at' => '2026-12-01T05:00'])->assertOk();
        $this->travelTo('2026-12-01 13:00:01');
        $this->assertPublicShows('content/show', 'Later');
    }

    public function test_a_time_that_has_passed_or_makes_no_sense_is_refused(): void
    {
        foreach (['2026-12-01T03:00', 'tomorrow'] as $at) {
            $this->publish('x', ['at' => $at])->assertStatus(422);
        }
        $this->assertPublicShows('activities/geocaching');
    }

    public function test_an_earlier_version_is_restored_into_the_draft(): void
    {
        $this->publish('first')->assertOk();
        $this->travel(1)->minutes();
        $second = $this->publish('second')->assertOk();
        $first = $second->json('state.history.1.id');

        $this->send('POST', 'content.pages.restore', ['version' => $first, 'token' => null])->assertOk();

        $this->get(route('content.pages.edit', 'geocaching'))->assertInertia(fn (Assert $page) => $page->where('content.title', 'first'));
        $this->assertPublicShows('content/show', 'second');
    }

    public function test_after_a_publish_an_older_leftover_draft_is_not_opened(): void
    {
        $this->publish('waiting', ['at' => '2026-12-02T09:00'])->assertOk();
        $this->save('newer')->assertOk();
        $this->send('POST', 'content.pages.unschedule')->assertOk();
        $this->send('POST', 'content.pages.publish', ['token' => $this->token()])->assertOk();

        $this->get(route('content.pages.edit', 'geocaching'))->assertInertia(fn (Assert $page) => $page
            ->where('content.title', 'newer')
            ->where('state.token', null));
    }

    public function test_the_preview_shows_the_draft_without_publishing_it(): void
    {
        $this->save('Not yet')->assertOk();

        $this->get(route('content.pages.preview', 'geocaching'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('content/show')
            ->where('title', 'Not yet')
            ->where('previewing', true));
        $this->assertPublicShows('activities/geocaching');
    }

    public function test_the_text_preview_returns_elements(): void
    {
        $this->call('POST', route('content.text'), [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['markdown' => "## A\n<b>x</b>"]))
            ->assertOk()
            ->assertJsonPath('tree.0.t', 'h2');
    }

    public function test_the_front_page_is_built_in_until_published_and_then_shows_the_edited_copy(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('home'));
        $this->get(route('content.pages.edit', 'home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('page.address', '/')->where('content.title', 'Mojave River Valley')->has('content.data.content', 4));

        $content = EditablePages::startingContent('home');
        $page = Page::create(['path' => '/', 'name' => 'Front page']);
        $versions = new PageVersions;
        $versions->publish($page, $this->editor, $versions->save($page, $content, $this->editor, null)->token());

        $this->get('/')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('content/show')->where('nav', 'home')->where('title', 'Mojave River Valley')->has('page.content', 4));
    }
}
