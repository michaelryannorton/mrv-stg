<?php

namespace App\Support\Content;

/**
 * The public pages that can be edited in the admin. Each has a starting copy of its words as blocks in
 * resources/content/pages/. Until a version is published, the public address shows the page built into the code.
 */
class EditablePages
{
    private const PAGES = [
        'home' => ['path' => '/', 'name' => 'Front page', 'route' => 'home', 'nav' => 'home'],
        'activities' => ['path' => 'activities', 'name' => 'Activities', 'route' => 'activities.index', 'nav' => 'activities'],
        'geocaching' => ['path' => 'activities/geocaching', 'name' => 'Geocaching', 'route' => 'activities.geocaching', 'nav' => 'geocaching'],
    ];

    /** @return array<string, array{path: string, name: string, route: string, nav: string}> */
    public static function all(): array
    {
        return self::PAGES;
    }

    /** @return array{path: string, name: string, route: string, nav: string} */
    public static function find(string $key): array
    {
        abort_unless(isset(self::PAGES[$key]), 404);

        return self::PAGES[$key];
    }

    /** @return array{title: string, description: string, data: array<string, mixed>} */
    public static function startingContent(string $key): array
    {
        self::find($key);

        return json_decode(file_get_contents(resource_path("content/pages/{$key}.json")), true, 64, JSON_THROW_ON_ERROR);
    }
}
