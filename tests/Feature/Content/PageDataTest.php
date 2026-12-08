<?php

namespace Tests\Feature\Content;

use App\Support\Content\ContentException;
use App\Support\Content\PageData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageDataTest extends TestCase
{
    use RefreshDatabase;

    /** The Geocaching page as it reads today, written as blocks: step 2 converts the page from this. */
    public function test_the_geocaching_page_passes_the_check_and_can_be_prepared(): void
    {
        $page = json_decode(file_get_contents(resource_path('content/pages/geocaching.json')), true);

        $checked = PageData::check($page['data']);

        $this->assertCount(7, $checked['content']);
        $this->assertCount(7, PageData::prepare($checked)['content']);
    }

    private function page(array ...$blocks): array
    {
        return ['root' => ['props' => []], 'content' => $blocks];
    }

    private function block(string $type, array $props = [], ?string $id = null): array
    {
        return ['type' => $type, 'props' => ['id' => $id ?? uniqid($type)] + $props];
    }

    private function assertRefused(array $page, string $because): void
    {
        try {
            PageData::check($page);
            $this->fail("Accepted a page that should be refused: {$because}");
        } catch (ContentException $e) {
            $this->assertStringContainsString($because, $e->getMessage());
        }
    }

    public function test_a_page_of_declared_blocks_is_accepted_as_sent(): void
    {
        $page = $this->page($this->block('Section', ['name' => 'Opening', 'background' => 'hero', 'content' => [
            $this->block('Intro', ['eyebrow' => '', 'title' => 'Title', 'lede' => 'Lede'], 'intro'),
            $this->block('Steps', ['items' => [['title' => 'One', 'text' => 'First']]], 'steps'),
        ]], 'section'));

        $checked = PageData::check($page);

        $this->assertSame('Opening', $checked['content'][0]['props']['name']);
        $this->assertSame('First', $checked['content'][0]['props']['content'][1]['props']['items'][0]['text']);
    }

    public function test_what_is_not_declared_is_refused(): void
    {
        $this->assertRefused($this->page($this->block('Script')), 'unknown kind');
        $this->assertRefused($this->page($this->block('Note', ['text' => 'a', 'onclick' => 'x'])), 'unknown setting');
        $this->assertRefused($this->page($this->block('Section', ['background' => 'neon'])), 'not one of the choices');
        $this->assertRefused($this->page($this->block('Steps', ['items' => [['title' => 'a', 'html' => 'b']]])), 'unknown setting');
        $this->assertRefused($this->page($this->block('Note', ['text' => ['an', 'array']])), 'must be text');
        $this->assertRefused($this->page($this->block('Note', ['text' => str_repeat('a', 1001)])), 'too long');
        $this->assertRefused($this->page($this->block('Picture', ['media' => 99])), 'not in the library');
        $this->assertRefused($this->page($this->block('Note', [], 'same'), $this->block('Note', [], 'same')), 'identifier');
    }

    public function test_only_web_and_site_addresses_are_accepted(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', '//elsewhere.example', '/\\elsewhere.example', 'https://a b'] as $address) {
            $this->assertRefused($this->page($this->block('Button', ['label' => 'x', 'href' => $address])), 'must start with');
        }
        PageData::check($this->page($this->block('Button', ['label' => 'x', 'href' => '/activities'])));
        PageData::check($this->page($this->block('Button', ['label' => 'x', 'href' => ''])));
    }

    public function test_a_picture_address_must_be_on_this_site(): void
    {
        foreach (['Picture', 'HeroPhoto', 'SpotlightCard'] as $type) {
            foreach (['https://elsewhere.example/a.jpg', 'http://elsewhere.example/a.jpg', '//elsewhere.example/a.jpg', 'data:image/png;base64,x'] as $address) {
                $this->assertRefused($this->page($this->block($type, ['src' => $address])), 'from the library or from this site');
            }
            PageData::check($this->page($this->block($type, ['src' => '/images/recreation/map.webp'])));
            PageData::check($this->page($this->block($type, ['src' => ''])));
        }
    }

    public function test_a_stored_page_is_made_usable_again_by_emptying_what_can_no_longer_be_saved(): void
    {
        $page = $this->page($this->block('Section', ['content' => [
            $this->block('Picture', ['media' => 99, 'src' => 'https://elsewhere.example/a.jpg', 'wanted' => 'A view'], 'gone'),
            $this->block('Picture', ['media' => null, 'src' => '/images/a.webp'], 'kept'),
        ]], 'section'));

        $usable = PageData::usable($page)['content'][0]['props']['content'];

        $this->assertSame([null, '', 'A view'], [$usable[0]['props']['media'], $usable[0]['props']['src'], $usable[0]['props']['wanted']]);
        $this->assertSame('/images/a.webp', $usable[1]['props']['src']);
        PageData::check(PageData::usable($page));
    }

    public function test_preparing_leaves_out_hidden_sections_and_editor_only_settings(): void
    {
        $checked = PageData::check($this->page(
            $this->block('Section', ['name' => 'Shown', 'hidden' => 'no', 'content' => [
                $this->block('RichText', ['markdown' => "## Head\n\nOne\nTwo"], 'text'),
                $this->block('Picture', ['media' => null, 'wanted' => 'A trail', 'shape' => 'wide'], 'picture'),
            ]], 'shown'),
            $this->block('Section', ['hidden' => 'yes', 'content' => [$this->block('Note', ['text' => 'secret'], 'note')]], 'hidden'),
        ));

        $prepared = PageData::prepare($checked);

        $this->assertCount(1, $prepared['content']);
        $this->assertArrayNotHasKey('name', $prepared['content'][0]['props']);
        $text = $prepared['content'][0]['props']['content'][0]['props'];
        $this->assertArrayNotHasKey('markdown', $text);
        $this->assertSame(['h2', 'p'], array_column($text['tree'], 't'));
        $this->assertSame(['text', 'br', 'text'], array_column($text['tree'][1]['children'], 't'));
        $this->assertArrayNotHasKey('media', $prepared['content'][0]['props']['content'][1]['props']);
        $this->assertStringNotContainsString('secret', json_encode($prepared));
    }

    public function test_the_front_page_starting_copy_passes_the_check_and_can_be_prepared(): void
    {
        $page = json_decode(file_get_contents(resource_path('content/pages/home.json')), true);

        $checked = PageData::check($page['data']);

        $this->assertCount(4, $checked['content']);
        $this->assertCount(4, PageData::prepare($checked)['content']);
    }

    public function test_a_card_may_only_point_to_a_page_of_the_site(): void
    {
        $this->assertRefused($this->page($this->block('SpotlightCard', ['page' => 'somewhere-else'])), 'not one of the choices');
        $this->assertRefused($this->page($this->block('DoorwayCard', ['links' => [['page' => 'https://example.org']]])), 'not one of the choices');
        $this->assertRefused($this->page($this->block('DoorwayCard', ['links' => [['address' => '/x']]])), 'unknown setting');
    }
}
