<?php

namespace Tests\Feature\Content;

use App\Models\Media;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Content\MediaStore;
use App\Services\Content\PageVersions;
use App\Support\Content\ContentException;
use App\Support\Content\SiteSettingsData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The site's name, default description and share picture, and the notice banner (logs/2026 1201 2023 Page Editing Step 3 Site Settings Built.md). */
class SiteSettingsTest extends TestCase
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

    private function picture(array $more = []): Media
    {
        return Media::create($more + [
            'key' => 'abc123', 'original_name' => 'valley.jpg', 'width' => 2000, 'height' => 1000, 'widths' => [480, 960, 1600],
            'bytes' => 1000, 'alt' => 'The valley at dawn', 'caption' => '', 'credit' => 'Ed Itor', 'license' => 'own',
        ]);
    }

    /** @return array<string, mixed> */
    private function settings(array $more = []): array
    {
        return $more + [
            'name' => 'Desert Hub',
            'description' => 'What is on in the desert.',
            'share_image' => null,
            'notice' => ['show' => false, 'tone' => 'info', 'text' => '', 'link' => null, 'dismissible' => true, 'from' => null, 'until' => null],
        ];
    }

    private function save(array $settings)
    {
        return $this->actingAs($this->editor)->call('PUT', route('content.settings.save'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($settings));
    }

    public function test_with_nothing_saved_the_pages_are_given_the_built_in_name_and_no_notice(): void
    {
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings', ['name' => 'Mojave River Valley', 'notice' => null]));
    }

    public function test_a_saved_name_is_given_to_the_pages(): void
    {
        $this->save($this->settings())->assertOk();

        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.name', 'Desert Hub')->where('site_settings.notice', null));
    }

    public function test_a_notice_that_is_on_is_given_with_a_key_that_changes_with_its_text(): void
    {
        $notice = ['show' => true, 'tone' => 'warning', 'text' => 'Smoke today.', 'link' => ['label' => 'Air quality', 'url' => '/air-quality'], 'dismissible' => true, 'from' => null, 'until' => null];
        $this->save($this->settings(['notice' => $notice]))->assertOk();
        $first = null;
        $this->actingAs($this->editor)->get('/overview')->assertInertia(function (Assert $p) use (&$first) {
            $p->where('site_settings.notice.text', 'Smoke today.')->where('site_settings.notice.tone', 'warning')
                ->where('site_settings.notice.link', ['label' => 'Air quality', 'url' => '/air-quality'])->where('site_settings.notice.dismissible', true);
            $first = $p->toArray()['props']['site_settings']['notice']['key'];
        });

        $this->save($this->settings(['notice' => ['text' => 'Smoke tomorrow.'] + $notice]))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.notice.key', fn ($key) => $key !== $first && strlen($key) === 12));
    }

    public function test_a_notice_follows_its_times_and_its_on_switch(): void
    {
        $notice = ['show' => true, 'tone' => 'info', 'text' => 'Hello.', 'link' => null, 'dismissible' => false, 'from' => '2026-12-01T09:00', 'until' => '2026-12-01T10:00'];
        // 12:00 UTC is 04:00 Pacific on 2026-12-01: before the start.
        $this->save($this->settings(['notice' => $notice]))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.notice', null));

        // 17:30 UTC is 09:30 Pacific: inside.
        $this->travelTo('2026-12-01 17:30:00');
        Cache::flush();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.notice.text', 'Hello.'));

        // 18:30 UTC is 10:30 Pacific: ended.
        $this->travelTo('2026-12-01 18:30:00');
        Cache::flush();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.notice', null));

        // Switched off, inside the window.
        $this->travelTo('2026-12-01 17:30:00');
        $this->save($this->settings(['notice' => ['show' => false] + $notice]));
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.notice', null));
    }

    public function test_the_settings_are_kept_for_a_minute_and_forgotten_when_saved_or_reset(): void
    {
        $this->save($this->settings(['name' => 'One']))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.name', 'One'));
        $this->save($this->settings(['name' => 'Two']))->assertOk();
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.name', 'Two'));

        $this->actingAs($this->editor)->deleteJson(route('content.settings.reset'))->assertOk();
        $this->assertSame(0, SiteSetting::count());
        $this->actingAs($this->editor)->get('/overview')->assertInertia(fn (Assert $p) => $p->where('site_settings.name', 'Mojave River Valley'));
    }

    public function test_the_screen_gets_the_saved_settings_the_built_in_words_and_the_pictures(): void
    {
        $picture = $this->picture();
        $this->save($this->settings(['share_image' => $picture->id]));

        $this->actingAs($this->editor)->get(route('content.settings.edit'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('content/settings')
            ->where('settings.name', 'Desert Hub')->where('settings.share_image', $picture->id)->where('saved.by', 'Ed Itor')
            ->where('builtIn.name', 'Mojave River Valley')->has('builtIn.description')->has('pictures', 1));
    }

    // ---- The tags in the page's <head>

    public function test_a_public_page_has_server_written_sharing_tags_with_the_site_defaults(): void
    {
        $picture = $this->picture();
        $this->save($this->settings(['share_image' => $picture->id]));

        $html = $this->actingAs($this->editor)->get('/overview')->assertOk()->getContent();

        $this->assertStringContainsString('<title inertia>Desert Hub</title>', $html);
        $this->assertStringContainsString('<meta inertia="description" name="description" content="What is on in the desert.">', $html);
        $this->assertStringContainsString('<meta property="og:site_name" content="Desert Hub">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Desert Hub">', $html);
        $this->assertStringContainsString('<meta property="og:description" content="What is on in the desert.">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost/overview">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        // 1600 is the smallest width of at least 1200; 2000 x 1000 scales to 1600 x 800.
        $this->assertStringContainsString('<meta property="og:image" content="http://localhost/storage/media/abc123/1600.webp">', $html);
        $this->assertStringContainsString('<meta property="og:image:width" content="1600">', $html);
        $this->assertStringContainsString('<meta property="og:image:height" content="800">', $html);
        $this->assertStringContainsString('<meta property="og:image:alt" content="The valley at dawn">', $html);
    }

    public function test_without_a_share_picture_the_card_is_the_small_kind_and_the_description_is_the_built_in_one(): void
    {
        $html = $this->actingAs($this->editor)->get('/overview')->getContent();

        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $html);
        $this->assertStringNotContainsString('og:image', $html);
        $this->assertStringContainsString('a starting point for locals', $html);
        $this->assertStringContainsString('<title inertia>Mojave River Valley</title>', $html);
    }

    public function test_a_page_made_in_the_editor_has_its_own_title_and_description_in_the_tags(): void
    {
        $page = Page::create(['path' => 'hiking', 'name' => 'Hiking', 'made' => true]);
        $versions = app(PageVersions::class);
        $versions->save($page, ['title' => 'Hiking in the valley', 'description' => 'Trails & more "to try".', 'data' => ['content' => []]], $this->editor, null);
        $versions->publish($page, $this->editor, $versions->draft($page)->token());
        $this->save($this->settings());

        $html = $this->get('/hiking')->assertOk()->getContent();

        $this->assertStringContainsString('<title inertia>Hiking in the valley — Desert Hub</title>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Hiking in the valley — Desert Hub">', $html);
        // Written as text: the quotes and ampersand are escaped.
        $this->assertStringContainsString('<meta inertia="description" name="description" content="Trails &amp; more &quot;to try&quot;.">', $html);
        $this->assertStringNotContainsString('What is on in the desert', $html);
    }

    public function test_the_tags_are_written_as_text_whatever_the_settings_say(): void
    {
        $this->save($this->settings(['name' => 'A "quoted" <b>name</b>', 'description' => '"><script>alert(1)</script>']))->assertOk();

        $html = $this->actingAs($this->editor)->get('/overview')->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>name</b>', $html);
        $this->assertStringContainsString('content="A &quot;quoted&quot; &lt;b&gt;name&lt;/b&gt;"', $html);
    }

    public function test_pages_that_are_not_public_get_no_sharing_tags(): void
    {
        foreach ([route('content.settings.edit'), route('content.pages.index'), route('dashboard')] as $address) {
            $html = $this->actingAs($this->editor)->get($address)->assertOk()->getContent();
            $this->assertStringNotContainsString('og:title', $html, $address);
            $this->assertStringNotContainsString('rel="canonical"', $html, $address);
        }
    }

    public function test_the_picture_in_use_cannot_be_deleted_from_the_library(): void
    {
        $picture = $this->picture();
        $this->save($this->settings(['share_image' => $picture->id]));

        $this->assertSame(['Site settings (the share picture)'], app(MediaStore::class)->usedBy($picture));

        $this->save($this->settings());
        $this->assertSame([], app(MediaStore::class)->usedBy($picture));
    }

    // ---- What is refused

    /** @return array<string, array{0: callable(array): array}> */
    public static function badSettings(): array
    {
        $on = ['show' => true, 'tone' => 'info', 'text' => 'Hi.', 'link' => null, 'dismissible' => true, 'from' => null, 'until' => null];

        return [
            'no name' => [fn ($s) => ['name' => ' '] + $s],
            'a long name' => [fn ($s) => ['name' => str_repeat('x', 61)] + $s],
            'a long description' => [fn ($s) => ['description' => str_repeat('x', 301)] + $s],
            'a picture that does not exist' => [fn ($s) => ['share_image' => 999] + $s],
            'a picture id as text' => [fn ($s) => ['share_image' => '1'] + $s],
            'a notice that is on with no text' => [fn ($s) => ['notice' => ['text' => ' '] + $on] + $s],
            'a long notice' => [fn ($s) => ['notice' => ['text' => str_repeat('x', 301)] + $on] + $s],
            'an unknown tone' => [fn ($s) => ['notice' => ['tone' => 'red'] + $on] + $s],
            'a link with a javascript address' => [fn ($s) => ['notice' => ['link' => ['label' => 'Go', 'url' => 'javascript:alert(1)']] + $on] + $s],
            'a link with an http address' => [fn ($s) => ['notice' => ['link' => ['label' => 'Go', 'url' => 'http://example.org']] + $on] + $s],
            'a link with an address and no label' => [fn ($s) => ['notice' => ['link' => ['label' => '', 'url' => '/x']] + $on] + $s],
            'a link with a label and no address' => [fn ($s) => ['notice' => ['link' => ['label' => 'Go', 'url' => '']] + $on] + $s],
            'a start that is not a time' => [fn ($s) => ['notice' => ['from' => 'tomorrow'] + $on] + $s],
            'a time that is not a day' => [fn ($s) => ['notice' => ['from' => '2026-02-31T08:00'] + $on] + $s],
            'an end before the start' => [fn ($s) => ['notice' => ['from' => '2026-12-02T08:00', 'until' => '2026-12-01T08:00'] + $on] + $s],
            'not settings' => [fn ($s) => []],
        ];
    }

    #[DataProvider('badSettings')]
    public function test_settings_that_are_not_valid_are_refused_and_nothing_is_saved(callable $make): void
    {
        $this->expectException(ContentException::class);

        try {
            SiteSettingsData::check($make($this->settings()));
        } finally {
            $this->assertSame(0, SiteSetting::count());
        }
    }

    public function test_a_picture_without_its_details_is_refused_with_what_is_missing(): void
    {
        $picture = $this->picture(['credit' => '', 'alt' => '']);

        $this->save($this->settings(['share_image' => $picture->id]))->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'a description (alt text)') && str_contains($m, 'a credit'));
    }

    public function test_an_off_notice_may_have_no_text_and_text_is_trimmed_and_tidied(): void
    {
        $saved = SiteSettingsData::check($this->settings(['name' => "  Desert \n  Hub  "]));

        $this->assertSame('Desert Hub', $saved['name']);
        $this->assertSame('', $saved['notice']['text']);
        $this->assertFalse(SiteSettingsData::noticeIsOn($saved['notice'], CarbonImmutable::now()));
    }

    public function test_the_save_answers_422_with_a_message_for_bad_settings(): void
    {
        $this->save($this->settings(['name' => '']))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'site name'));
        $this->assertSame(0, SiteSetting::count());
    }

    public function test_only_administrators_and_editors_can_see_or_change_the_settings(): void
    {
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->get(route('content.settings.edit'))->assertForbidden();
        $this->actingAs($visitor)->putJson(route('content.settings.save'), $this->settings())->assertForbidden();
        $this->actingAs($visitor)->deleteJson(route('content.settings.reset'))->assertForbidden();
        $this->assertSame(0, SiteSetting::count());
    }
}
