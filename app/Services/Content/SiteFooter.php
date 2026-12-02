<?php

namespace App\Services\Content;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * The public footer, saved the same way as the header menu (SiteMenu): it applies at once, one saved copy, and until
 * one is saved the footer is the one built into the code. What a visitor's page is given is made by forFooter():
 * hidden links and made pages with no live version are left out, social icons with no address are left out, and it
 * is kept 60 seconds.
 */
class SiteFooter
{
    public const KEY = 'footer';

    private const CACHE = 'site.footer';

    public function __construct(private SiteMenu $menu) {}

    public function row(): ?SiteSetting
    {
        return SiteSetting::where('key', self::KEY)->first();
    }

    /** @param array<string, mixed> $footer Already checked by FooterData::check. */
    public function save(array $footer, User $user): void
    {
        SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $footer, 'updated_by' => $user->id]);
        self::forget();
    }

    public function reset(): void
    {
        SiteSetting::where('key', self::KEY)->delete();
        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** @return array<string, mixed>|null null: the footer built into the code */
    public function forFooter(): ?array
    {
        return Cache::remember(self::CACHE, 60, function () {
            $saved = $this->row()?->value;
            if ($saved === null) {
                return ['footer' => null];
            }

            return ['footer' => [
                'tagline' => $saved['tagline'],
                'social' => array_values(array_filter($saved['social'], fn (array $one) => $one['url'] !== '')),
                'explore' => ['heading' => $saved['explore']['heading'], 'items' => $this->menu->resolve($saved['explore']['items'])],
                'subscribe' => $saved['subscribe'],
            ]];
        })['footer'];
    }
}
