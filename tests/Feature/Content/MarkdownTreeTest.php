<?php

namespace Tests\Feature\Content;

use App\Support\Content\MarkdownTree;
use Tests\TestCase;

/** What stored text and stored blocks can turn into. */
class MarkdownTreeTest extends TestCase
{
    private function tags(array $nodes): array
    {
        $tags = [];
        array_walk_recursive($nodes, function ($value, $key) use (&$tags) {
            if ($key === 't' && $value !== 'text') {
                $tags[] = $value;
            }
        });

        return $tags;
    }

    public function test_ordinary_markdown_becomes_the_matching_elements(): void
    {
        $tree = MarkdownTree::make("## Title\n\nSome **bold** and *soft* [words](https://example.com).\n\n- one\n- two\n\n> said\n\n| a | b |\n|---|---|\n| 1 | 2 |");

        $this->assertSame(['h2', 'p', 'strong', 'em', 'a', 'ul', 'li', 'li', 'blockquote', 'p', 'table', 'thead', 'tr', 'th', 'th', 'tbody', 'tr', 'td', 'td'], $this->tags($tree));
    }

    public function test_a_new_line_stays_a_new_line_however_it_was_written(): void
    {
        $plain = MarkdownTree::make("one\ntwo");

        $this->assertSame(['p', 'br'], $this->tags($plain));
        $this->assertSame($plain, MarkdownTree::make("one\\\ntwo"));
    }

    public function test_a_first_level_heading_becomes_second_level(): void
    {
        $this->assertSame('h2', MarkdownTree::make('# Big')[0]['t']);
    }

    public function test_typed_html_stays_visible_text(): void
    {
        $tree = MarkdownTree::make("<script>alert(1)</script>\n\nTown <b>names</b>");

        $this->assertSame(['p', 'p'], $this->tags($tree));
        $this->assertStringContainsString('<script>alert(1)<', json_encode($tree, JSON_UNESCAPED_SLASHES));
    }

    public function test_addresses_that_could_run_code_or_reach_outside_are_not_used(): void
    {
        $tree = MarkdownTree::make('[a](javascript:alert(1)) [b](data:text/html;base64,AA) [c](//evil.example) ![d](https://evil.example/p.png) [e](/activities)');

        $this->assertSame(['p', 'a'], $this->tags($tree));
        $this->assertSame('/activities', array_values(array_filter($tree[0]['children'], fn ($n) => $n['t'] === 'a'))[0]['href']);
        $this->assertStringNotContainsString('evil.example', json_encode($tree, JSON_UNESCAPED_SLASHES));
    }
}
