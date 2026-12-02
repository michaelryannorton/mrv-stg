<?php

namespace App\Services\Content;

use App\Models\Media;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Content\SiteSettingsData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The site's name, default description, default share picture and notice banner, saved like the header menu and the
 * footer (one row in site_settings, key `site`; applied when saved; no draft). Until one is saved the built-in name
 * and description are used, with no share picture and no notice. What a page is given is made by resolved() and kept
 * for 60 seconds, so a notice starts and ends within a minute of its times.
 */
class SiteSettings
{
    public const KEY = 'site';

    private const CACHE = 'site.settings';

    public function row(): ?SiteSetting
    {
        return SiteSetting::where('key', self::KEY)->first();
    }

    /** @param array<string, mixed> $settings Already checked by SiteSettingsData::check. */
    public function save(array $settings, User $user): void
    {
        SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $settings, 'updated_by' => $user->id]);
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

    /** Whether a picture is the site's share picture (it then cannot be deleted from the library). */
    public function usesPicture(Media $media): bool
    {
        return ($this->row()?->value['share_image'] ?? null) === $media->id;
    }

    /**
     * @return array{name: string, description: string, image: ?array{url: string, width: int, height: int, alt: string}, notice: ?array<string, mixed>}
     */
    public function resolved(): array
    {
        return Cache::remember(self::CACHE, 60, function () {
            $saved = $this->row()?->value;
            $media = ($saved['share_image'] ?? null) ? Media::find($saved['share_image']) : null;
            // Wide enough for a link preview: the smallest width of at least 1200 pixels, else the widest.
            $width = $media ? (collect($media->widths)->sort()->first(fn ($w) => $w >= 1200) ?? max($media->widths)) : null;

            $notice = $saved['notice'] ?? null;
            if ($notice && ! SiteSettingsData::noticeIsOn($notice, CarbonImmutable::now())) {
                $notice = null;
            }

            return [
                'name' => $saved['name'] ?? SiteSettingsData::BUILT_IN_NAME,
                'description' => ($saved['description'] ?? '') !== '' ? $saved['description'] : SiteSettingsData::BUILT_IN_DESCRIPTION,
                'image' => $media ? [
                    'url' => url($media->url($width)),
                    'width' => $width,
                    'height' => (int) round($media->height * $width / $media->width),
                    'alt' => $media->alt,
                ] : null,
                'notice' => $notice ? [
                    'tone' => $notice['tone'],
                    'text' => $notice['text'],
                    'link' => $notice['link'],
                    'dismissible' => $notice['dismissible'],
                    // A new text brings the notice back for people who dismissed the old one.
                    'key' => substr(sha1($notice['text'].($notice['link']['url'] ?? '')), 0, 12),
                ] : null,
            ];
        });
    }

    /** What every public page is given: the name and the notice (the rest is for the sharing tags). */
    public function forPages(): array
    {
        $resolved = $this->resolved();

        return ['name' => $resolved['name'], 'notice' => $resolved['notice']];
    }
}
