<?php

namespace App\Services\Content;

use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Content\MenuData;
use Illuminate\Support\Facades\Cache;

/**
 * The public header menu. An administrator or editor saves it (it applies at once: no draft and no second person's
 * approval, as Michael decided for pages); until one is saved, the header is the one built into the code
 * (resources/js/components/mrv/navigation.ts). What a visitor's page is given is made by forHeader(): hidden items,
 * made pages with no live version and groups left empty are left out, and a made page's address is its present one.
 * That is kept for a minute, so a scheduled page appears in the menu within a minute of its time.
 */
class SiteMenu
{
    public const KEY = 'header_menu';

    private const CACHE = 'site.header-menu';

    public function __construct(private PageVersions $versions) {}

    public function row(): ?SiteSetting
    {
        return SiteSetting::where('key', self::KEY)->first();
    }

    /** @param array{items: list<array<string, mixed>>} $menu Already checked by MenuData::check. */
    public function save(array $menu, User $user): void
    {
        SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $menu, 'updated_by' => $user->id]);
        self::forget();
    }

    /** Back to the header built into the code. */
    public function reset(): void
    {
        SiteSetting::where('key', self::KEY)->delete();
        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /**
     * What the public pages are given, or null for the header built into the code.
     *
     * @return list<array<string, mixed>>|null
     */
    public function forHeader(): ?array
    {
        return Cache::remember(self::CACHE, 60, function () {
            $saved = $this->row()?->value['items'] ?? null;

            return ['menu' => $saved === null ? null : $this->resolve($saved)];
        })['menu'];
    }

    /**
     * Items as saved, made ready for a visitor's page. Also used for the footer's link list.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function resolve(array $items): array
    {
        $madeIds = [];
        foreach ($items as $item) {
            foreach (($item['kind'] === 'group' ? $item['children'] : [$item]) as $one) {
                if ($one['kind'] === 'made') {
                    $madeIds[] = $one['page'];
                }
            }
        }
        $made = $madeIds === [] ? collect() : Page::where('made', true)->whereIn('id', $madeIds)->get()->keyBy('id');

        $one = function (array $item) use ($made): ?array {
            if ($item['hidden']) {
                return null;
            }

            return match ($item['kind']) {
                'page' => ['id' => $item['id'], 'kind' => 'page', 'page' => $item['page'], 'label' => $item['label']],
                'link' => ['id' => $item['id'], 'kind' => 'link', 'href' => $item['url'], 'label' => $item['label']],
                'made' => ($page = $made[$item['page']] ?? null) && $this->versions->live($page)
                    // The id is the one a made page passes as its `nav`, so the header marks it as the current page.
                    ? ['id' => 'page-'.$page->id, 'kind' => 'link', 'href' => '/'.$page->path, 'label' => $item['label']]
                    : null,
                default => null,
            };
        };

        $out = [];
        foreach ($items as $item) {
            if ($item['kind'] !== 'group') {
                if ($resolved = $one($item)) {
                    $out[] = $resolved;
                }

                continue;
            }
            $children = array_values(array_filter(array_map($one, $item['children'])));
            if (! $item['hidden'] && $children !== []) {
                $out[] = ['id' => $item['id'], 'kind' => 'group', 'label' => $item['label'], 'children' => $children];
            }
        }

        return $out;
    }
}
