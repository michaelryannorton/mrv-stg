<?php

namespace App\Support\Content;

use App\Models\Page;

/**
 * The pages that can be edited in the admin. Two kinds:
 *
 * - Built-in pages, listed here, each with a starting copy of its words as blocks in resources/content/pages/. Until a
 *   version is published, the public address shows the page built into the code.
 * - Pages made in the editor, kept in the `pages` table with `made = true`, at an address their maker chose. Their key
 *   in the editor's addresses is the page's number, so renaming a page never breaks the editor's links.
 *
 * A definition is `{path, name, route, nav, made, id}`: `route` and `nav` are null for a made page (it has no coded
 * route and no highlighted item in the header yet), and `address` is the public address with its leading slash.
 */
class EditablePages
{
    private const PAGES = [
        'home' => ['path' => '/', 'name' => 'Front page', 'route' => 'home', 'nav' => 'home'],
        'activities' => ['path' => 'activities', 'name' => 'Activities', 'route' => 'activities.index', 'nav' => 'activities'],
        'geocaching' => ['path' => 'activities/geocaching', 'name' => 'Geocaching', 'route' => 'activities.geocaching', 'nav' => 'geocaching'],
    ];

    /** The built-in pages by key. */
    public static function all(): array
    {
        return array_map(fn (array $page) => self::define($page), self::PAGES);
    }

    /** The pages made in the editor, oldest first, by key (their number). */
    public static function made(): array
    {
        $out = [];
        foreach (Page::where('made', true)->orderBy('id')->get() as $page) {
            $out[(string) $page->id] = self::fromRecord($page);
        }

        return $out;
    }

    /** @return array{path: string, name: string, route: ?string, nav: ?string, made: bool, id: ?int, address: string} */
    public static function find(string $key): array
    {
        if (isset(self::PAGES[$key])) {
            return self::define(self::PAGES[$key]);
        }
        $page = ctype_digit($key) ? Page::where('made', true)->find((int) $key) : null;
        abort_unless($page, 404);

        return self::fromRecord($page);
    }

    /** @return array{title: string, description: string, data: array<string, mixed>} */
    public static function startingContent(string $key): array
    {
        abort_unless(isset(self::PAGES[$key]), 404);

        return json_decode(file_get_contents(resource_path("content/pages/{$key}.json")), true, 64, JSON_THROW_ON_ERROR);
    }

    /** What a new page starts with when it is made from nothing: its title as a heading. */
    public static function blankContent(string $title): array
    {
        return [
            'title' => $title,
            'description' => '',
            'data' => ['root' => ['props' => (object) []], 'content' => [
                ['type' => 'SectionHeading', 'props' => ['id' => 'SectionHeading-1', 'title' => $title, 'intro' => '']],
            ]],
        ];
    }

    private static function define(array $page): array
    {
        return $page + ['made' => false, 'id' => null, 'address' => route($page['route'], [], false)];
    }

    private static function fromRecord(Page $page): array
    {
        return [
            'path' => $page->path, 'name' => $page->name, 'route' => null, 'nav' => 'page-'.$page->id,
            'made' => true, 'id' => $page->id, 'address' => '/'.$page->path,
        ];
    }
}
