<?php

namespace App\Support\Content;

use App\Models\Media;
use Carbon\CarbonImmutable;

/**
 * The site's own settings as an editor saves them, checked and cleaned:
 *
 * - `name`: the site's name (1 to 60 characters), used for the wordmark, the page titles, the copyright line and the
 *   sharing tags (not in body text, which says what it says);
 * - `description`: what a page with no description of its own says about the site to search engines and link
 *   previews (up to 300 characters);
 * - `share_image`: a picture from the library, or null; it must have its description, credit and license;
 * - `notice`: a banner above the header: whether it shows, its tone, its text, an optional link, whether a visitor can
 *   dismiss it, and an optional time to start and to end (Pacific, as pages are scheduled).
 */
class SiteSettingsData
{
    public const BUILT_IN_NAME = 'Mojave River Valley';

    public const BUILT_IN_DESCRIPTION = 'Weather, geography, and attractions across the Mojave River Valley — a starting point for locals to explore the place they already call home.';

    private const ZONE = 'America/Los_Angeles';

    /**
     * @return array<string, mixed>
     *
     * @throws ContentException
     */
    public static function check(mixed $settings): array
    {
        if (! is_array($settings)) {
            throw new ContentException('The settings are not valid.');
        }
        $notice = is_array($settings['notice'] ?? null) ? $settings['notice'] : [];

        return [
            'name' => self::text($settings['name'] ?? null, 'The site name', 60),
            'description' => self::text($settings['description'] ?? null, 'The description', 300, true),
            'share_image' => self::image($settings['share_image'] ?? null),
            'notice' => self::notice($notice),
        ];
    }

    private static function text(mixed $value, string $what, int $max, bool $mayBeEmpty = false): string
    {
        $text = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';
        if ((! $mayBeEmpty && $text === '') || mb_strlen($text) > $max) {
            throw new ContentException("{$what} must be ".($mayBeEmpty ? '' : 'at least one character and ')."at most {$max} characters.");
        }

        return $text;
    }

    private static function image(mixed $id): ?int
    {
        if ($id === null) {
            return null;
        }
        $media = is_int($id) ? Media::find($id) : null;
        if (! $media) {
            throw new ContentException('The share picture is not in the library.');
        }
        if ($missing = $media->missingDetails()) {
            throw new ContentException('The share picture needs '.implode(', ', $missing).' before it can be used. Add them at Pictures.');
        }

        return $media->id;
    }

    /** @return array{show: bool, tone: string, text: string, link: ?array{label: string, url: string}, dismissible: bool, from: ?string, until: ?string} */
    private static function notice(array $notice): array
    {
        $show = ($notice['show'] ?? false) === true;
        $tone = $notice['tone'] ?? 'info';
        if (! in_array($tone, ['info', 'warning'], true)) {
            throw new ContentException('The notice tone must be info or warning.');
        }
        $text = self::text($notice['text'] ?? null, 'The notice text', 300, ! $show);

        $link = null;
        $label = is_string($notice['link']['label'] ?? null) ? trim($notice['link']['label']) : '';
        $url = is_string($notice['link']['url'] ?? null) ? trim($notice['link']['url']) : '';
        if ($label !== '' || $url !== '') {
            // The same address rule as the menus: this site, or https. The check is made by a one-item menu check.
            $item = MenuData::items([['id' => 'n', 'kind' => 'link', 'label' => $label === '' ? '-' : $label, 'url' => $url, 'hidden' => false]], groups: false, max: 1)[0];
            if ($label === '' || mb_strlen($label) > 40) {
                throw new ContentException('Give the notice link a label of up to 40 characters, or clear its address.');
            }
            $link = ['label' => $label, 'url' => $item['url']];
        }

        $from = self::time($notice['from'] ?? null, 'The start time');
        $until = self::time($notice['until'] ?? null, 'The end time');
        if ($from && $until && $until <= $from) {
            throw new ContentException('The notice must end after it starts.');
        }

        return [
            'show' => $show,
            'tone' => $tone,
            'text' => $text,
            'link' => $link,
            'dismissible' => ($notice['dismissible'] ?? false) === true,
            'from' => $from,
            'until' => $until,
        ];
    }

    /** A Pacific date and time as typed ("2026-12-05T08:00"), or null. */
    private static function time(mixed $value, string $what): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $value)
            || CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, self::ZONE)->format('Y-m-d\TH:i') !== $value) {
            throw new ContentException("{$what} is not a date and time.");
        }

        return $value;
    }

    /** Whether the notice shows at this moment. */
    public static function noticeIsOn(array $notice, CarbonImmutable $now): bool
    {
        if (! $notice['show'] || $notice['text'] === '') {
            return false;
        }
        $at = fn (?string $local) => $local ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, self::ZONE) : null;

        return ($at($notice['from']) === null || $at($notice['from'])->lte($now))
            && ($at($notice['until']) === null || $at($notice['until'])->gt($now));
    }
}
