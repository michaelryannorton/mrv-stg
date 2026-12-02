<?php

namespace App\Support\Content;

use App\Models\Page;

/**
 * The header menu as an editor saves it, checked and cleaned. An item is one of:
 *
 * - `page`: a page the code serves, by its id in the site navigation (the ids in resources/content/menu-pages.json);
 * - `made`: a page made in the editor, by its number;
 * - `link`: an address on this site (starting with one slash) or an https address;
 * - `group`: a dropdown of up to 15 of the others (a group holds no group).
 *
 * Every item has an `id` of its own (unique in the menu), a `label` and `hidden`. The order is the list's order.
 */
class MenuData
{
    public const MAX_TOP = 12;

    public const MAX_CHILDREN = 15;

    public const MAX_LABEL = 40;

    /** @return list<string> The ids of the pages the code serves that a menu may link to. */
    public static function builtInPages(): array
    {
        return json_decode(file_get_contents(resource_path('content/menu-pages.json')), true, 8, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     *
     * @throws ContentException
     */
    public static function check(mixed $menu, bool $groups = true, int $max = self::MAX_TOP): array
    {
        return ['items' => self::items(is_array($menu) ? ($menu['items'] ?? null) : null, $groups, $max)];
    }

    /**
     * A list of items, as the header menu holds it or (with no groups) as the footer's Explore list does.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ContentException
     */
    public static function items(mixed $items, bool $groups = true, int $max = self::MAX_TOP): array
    {
        if (! is_array($items) || ! array_is_list($items) || $items === []) {
            throw new ContentException('The list has no items.');
        }
        if (count($items) > $max) {
            throw new ContentException("The list can have at most {$max} items.");
        }
        $ids = [];
        $madeIds = [];
        // Not an arrow function: those take $ids and $madeIds by value, and the checks need to see the earlier items.
        $clean = array_map(function ($item) use (&$ids, &$madeIds, $groups) {
            return self::item($item, $groups, $ids, $madeIds);
        }, $items);

        $found = $madeIds === [] ? [] : Page::where('made', true)->whereIn('id', array_unique($madeIds))->pluck('id')->all();
        if ($missing = array_diff($madeIds, $found)) {
            throw new ContentException('A page in the menu does not exist.');
        }

        return $clean;
    }

    private static function item(mixed $item, bool $top, array &$ids, array &$madeIds): array
    {
        if (! is_array($item)) {
            throw new ContentException('An item is not valid.');
        }
        $id = $item['id'] ?? null;
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id) || isset($ids[$id])) {
            throw new ContentException('A menu item has no identifier of its own.');
        }
        $ids[$id] = true;

        $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL) {
            throw new ContentException('Give every item a label of up to '.self::MAX_LABEL.' characters.');
        }
        $out = ['id' => $id, 'kind' => $item['kind'] ?? null, 'label' => $label, 'hidden' => ($item['hidden'] ?? false) === true];

        switch ($out['kind']) {
            case 'page':
                if (! in_array($item['page'] ?? null, self::builtInPages(), true)) {
                    throw new ContentException("The menu item \"{$label}\" links to a page that does not exist.");
                }
                $out['page'] = $item['page'];
                break;
            case 'made':
                if (! is_int($item['page'] ?? null)) {
                    throw new ContentException("The menu item \"{$label}\" links to a page that does not exist.");
                }
                $out['page'] = $item['page'];
                $madeIds[] = $item['page'];
                break;
            case 'link':
                $out['url'] = self::url($item['url'] ?? null, $label);
                break;
            case 'group':
                if (! $top) {
                    throw new ContentException('A group is not allowed here.');
                }
                $children = $item['children'] ?? [];
                if (! is_array($children) || ! array_is_list($children) || count($children) > self::MAX_CHILDREN) {
                    throw new ContentException("The group \"{$label}\" can hold at most ".self::MAX_CHILDREN.' items.');
                }
                $out['children'] = array_map(function ($child) use (&$ids, &$madeIds) {
                    return self::item($child, false, $ids, $madeIds);
                }, $children);
                break;
            default:
                throw new ContentException('A menu item is of an unknown kind.');
        }

        return $out;
    }

    /** An address on this site, or an https address. Nothing else (no javascript:, data:, or http:). */
    private static function url(mixed $url, string $label): string
    {
        $url = is_string($url) ? trim($url) : '';
        $onSite = preg_match('#^/(?!/)[^\s\\\\]*$#', $url) === 1;
        $secure = preg_match('#^https://[^\s/\\\\@]+(/[^\s\\\\]*)?$#i', $url) === 1;
        if ((! $onSite && ! $secure) || strlen($url) > 300) {
            throw new ContentException("The link for \"{$label}\" must be an address on this site, starting with a slash, or one starting with https://.");
        }

        return $url;
    }
}
