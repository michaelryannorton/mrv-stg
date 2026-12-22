<?php

namespace App\Support;

use App\Services\Content\SiteSettings;
use Illuminate\Support\Str;

/**
 * The tags in a public page's <head> that search engines and link previews read. They are written by the server,
 * because the crawlers behind a link preview do not run the page's JavaScript. Pages made in the editor carry their
 * own title and description; every other public page is described by the site's name and default description
 * (their own titles are set in the browser). Pages that are not public (admin, account, sign-in) get none.
 */
class ShareTags
{
    /** Components (by name) that are public pages. */
    private const PUBLIC = [
        'home', 'overview/', 'city/', 'garden/', 'airquality/', 'earthquakes/', 'groundwater/', 'climate/', 'art/', 'route66/',
        'markets/', 'data/', 'events/', 'channels/', 'submit/', 'activities/', 'content/show', 'groups/index', 'groups/public', 'groups/events/public',
        'museums/', 'outdoors/', 'galleries/', 'find-help/', 'lead-a-group/',
    ];

    /**
     * @param  array{component?: string, props?: array<string, mixed>}  $page
     * @return array{title: string, description: string, url: string, site_name: string, image: ?array<string, mixed>, structured: ?array<string, mixed>}|null
     */
    public static function for(array $page, string $url): ?array
    {
        $component = (string) ($page['component'] ?? '');
        if (! Str::startsWith($component, self::PUBLIC)) {
            return null;
        }
        $site = app(SiteSettings::class)->resolved();
        $props = $page['props'] ?? [];
        // Pages made in the editor and public group pages bring their own words.
        $own = in_array($component, ['content/show', 'groups/public', 'groups/events/public'], true);
        $title = $own && is_string($props['title'] ?? null) && $props['title'] !== '' ? $props['title'] : null;
        $description = $own && is_string($props['description'] ?? null) && trim($props['description']) !== '' ? $props['description'] : $site['description'];
        // A museum's page is described by the museum, and shows its first picture when that picture is of the museum itself.
        $museum = $component === 'museums/show' && is_array($props['museum'] ?? null) ? $props['museum'] : null;
        if ($museum !== null && is_string($museum['name'] ?? null) && $museum['name'] !== '') {
            $title = $museum['name'];
            if (is_string($museum['summary'] ?? null) && trim($museum['summary']) !== '') {
                $description = $museum['summary'];
            }
        }

        return [
            'title' => $title === null || $title === $site['name'] ? $site['name'] : "{$title} — {$site['name']}",
            'description' => $description,
            'url' => $url,
            'site_name' => $site['name'],
            // A public group or event page says what it is, for search engines (Support\Groups\StructuredData).
            'structured' => Str::startsWith($component, 'groups/') ? ($props['structuredData'] ?? null) : null,
            // A public group or event page shows its own picture, where it has one.
            'image' => (Str::startsWith($component, 'groups/') ? ($props['shareImage'] ?? null) : null) ?? self::museumImage($museum) ?? $site['image'],
        ];
    }

    /** @param  array<string, mixed>|null  $museum */
    private static function museumImage(?array $museum): ?array
    {
        $first = $museum['pictures'][0] ?? null;
        if (! is_array($first) || ($first['label'] ?? null) !== null || ! is_string($first['src'] ?? null)) {
            return null;
        }

        return ['url' => url($first['src']), 'width' => (int) $first['width'], 'height' => (int) $first['height'], 'alt' => (string) ($first['alt'] ?? '')];
    }
}
