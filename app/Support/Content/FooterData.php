<?php

namespace App\Support\Content;

/**
 * The footer as an editor saves it, checked and cleaned:
 *
 * - `tagline`: the line under the wordmark (up to 200 characters, plain text);
 * - `social`: an address for each of the nine networks whose icons the footer has (resources/content/footer-social.json),
 *   or an empty one to leave the icon out; https only;
 * - `explore`: the heading and the list of links (the header menu's items, with no groups; up to 24);
 * - `subscribe`: whether the Subscribe area shows, its heading and its line of text. The form itself, which posts to
 *   the organization's Mailchimp list, stays in the code, as does the data attribution at the bottom.
 */
class FooterData
{
    public const MAX_EXPLORE = 24;

    /** @return list<string> */
    public static function networks(): array
    {
        return json_decode(file_get_contents(resource_path('content/footer-social.json')), true, 8, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ContentException
     */
    public static function check(mixed $footer): array
    {
        if (! is_array($footer)) {
            throw new ContentException('The footer is not valid.');
        }
        $subscribe = is_array($footer['subscribe'] ?? null) ? $footer['subscribe'] : [];
        $explore = is_array($footer['explore'] ?? null) ? $footer['explore'] : [];

        return [
            'tagline' => self::text($footer['tagline'] ?? null, 'The tagline', 200, true),
            'social' => self::social($footer['social'] ?? null),
            'explore' => [
                'heading' => self::text($explore['heading'] ?? null, 'The heading of the link list', 40),
                'items' => MenuData::items($explore['items'] ?? null, groups: false, max: self::MAX_EXPLORE),
            ],
            'subscribe' => [
                'show' => ($subscribe['show'] ?? false) === true,
                'heading' => self::text($subscribe['heading'] ?? null, 'The heading of the Subscribe area', 40),
                'text' => self::text($subscribe['text'] ?? null, 'The line under the Subscribe heading', 200, true),
            ],
        ];
    }

    private static function text(mixed $value, string $what, int $max, bool $mayBeEmpty = false): string
    {
        $text = is_string($value) ? trim($value) : '';
        if ((! $mayBeEmpty && $text === '') || mb_strlen($text) > $max) {
            throw new ContentException("{$what} must be ".($mayBeEmpty ? '' : 'at least one character and ')."at most {$max} characters.");
        }

        return $text;
    }

    /** @return list<array{name: string, url: string}> */
    private static function social(mixed $social): array
    {
        if (! is_array($social) || ! array_is_list($social)) {
            throw new ContentException('The social links are not valid.');
        }
        $names = self::networks();
        $out = [];
        foreach ($social as $one) {
            $name = is_array($one) ? ($one['name'] ?? null) : null;
            if (! in_array($name, $names, true) || isset($out[$name])) {
                throw new ContentException('A social link is for a network the footer does not have, or is repeated.');
            }
            $url = is_string($one['url'] ?? null) ? trim($one['url']) : '';
            if ($url !== '' && (strlen($url) > 300 || ! preg_match('#^https://[^\s/\\\\@]+(/[^\s\\\\]*)?$#i', $url))) {
                throw new ContentException("The address for {$name} must start with https://, or be left empty to leave the icon out.");
            }
            $out[$name] = ['name' => $name, 'url' => $url];
        }

        return array_values($out);
    }
}
