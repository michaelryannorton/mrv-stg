<?php

namespace App\Support\Content;

use App\Models\Media;

/** The blocks of one page: checking what an editor sends, and preparing it for a visitor. */
class PageData
{
    private const MAX_BYTES = 500_000;

    private const MAX_DEPTH = 5;

    private const MAX_BLOCKS_IN_A_LIST = 100;

    /** Block types that can show a picture from the library through their `media` setting. */
    public const PICTURE_BLOCKS = ['Picture', 'HeroPhoto', 'SpotlightCard'];

    /**
     * Returns the page with only declared settings, or throws saying what is wrong.
     *
     * @return array{root: array{props: object}, content: list<array<string, mixed>>}
     */
    public static function check(mixed $page): array
    {
        if (! is_array($page) || ! is_array($page['content'] ?? null)) {
            throw new ContentException('The page has no list of blocks.');
        }
        if (strlen((string) json_encode($page)) > self::MAX_BYTES) {
            throw new ContentException('The page is too large to save.');
        }
        $ids = [];

        return ['root' => ['props' => (object) []], 'content' => self::blocks($page['content'], 0, $ids)];
    }

    private static function blocks(array $blocks, int $depth, array &$ids): array
    {
        if ($depth > self::MAX_DEPTH || count($blocks) > self::MAX_BLOCKS_IN_A_LIST) {
            throw new ContentException('The page has too many blocks, or blocks nested too deeply.');
        }
        $definitions = BlockDefinitions::all();

        return array_map(function ($block) use ($depth, &$ids, $definitions) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            $props = is_array($block) ? ($block['props'] ?? null) : null;
            if (! is_string($type) || ! isset($definitions[$type]) || ! is_array($props)) {
                throw new ContentException('A block is of an unknown kind.');
            }
            $id = $props['id'] ?? null;
            if (! is_string($id) || $id === '' || strlen($id) > 100 || isset($ids[$id])) {
                throw new ContentException("A {$type} block has no identifier of its own.");
            }
            $ids[$id] = true;

            $fields = $definitions[$type]['fields'];
            $unknown = array_diff(array_keys($props), array_keys($fields), ['id']);
            if ($unknown !== []) {
                throw new ContentException("A {$type} block has an unknown setting: ".implode(', ', $unknown).'.');
            }
            $out = ['id' => $id];
            foreach ($fields as $name => $field) {
                if ($field['type'] === 'slot') {
                    $out[$name] = self::blocks(is_array($props[$name] ?? null) ? array_values($props[$name]) : [], $depth + 1, $ids);
                } elseif (array_key_exists($name, $props)) {
                    $out[$name] = self::value($props[$name], $field, "{$type}, {$name}");
                }
            }

            return ['type' => $type, 'props' => $out];
        }, array_values($blocks));
    }

    private static function value(mixed $value, array $field, string $where): mixed
    {
        $fail = fn (string $why) => throw new ContentException("{$where}: {$why}");

        switch ($field['type']) {
            case 'text':
            case 'markdown':
                if (! is_string($value)) {
                    $fail('this setting must be text.');
                }
                if (mb_strlen($value) > $field['max']) {
                    $fail('the text is too long.');
                }

                return $value;
            case 'choice':
                if (! in_array($value, $field['options'], true)) {
                    $fail('not one of the choices.');
                }

                return $value;
            case 'href':
                if (! is_string($value) || strlen($value) > 2000 || ($value !== '' && ! preg_match('#^(https?://|/(?!/))[^\s\\\\]*$#i', $value))) {
                    $fail('an address must start with https://, http:// or /.');
                }

                return $value;
            case 'src':
                // A picture's own address: on this site. One from elsewhere would be published with no credit or license.
                if (! is_string($value) || strlen($value) > 2000 || ($value !== '' && ! self::onSite($value))) {
                    $fail('a picture must come from the library or from this site. Add it at Pictures, then choose it here.');
                }

                return $value;
            case 'number':
                if (! is_int($value) || $value < 0 || $value > 20000) {
                    $fail('this setting must be a whole number.');
                }

                return $value;
            case 'media':
                if ($value === null) {
                    return null;
                }
                if (! is_int($value) || ! Media::whereKey($value)->exists()) {
                    $fail('that picture is not in the library.');
                }

                return $value;
            case 'list':
                if (! is_array($value) || count($value) > $field['max']) {
                    $fail('too many items.');
                }

                return array_map(function ($item) use ($field, $fail, $where) {
                    if (! is_array($item) || array_diff(array_keys($item), array_keys($field['fields'])) !== []) {
                        $fail('an item has an unknown setting.');
                    }
                    foreach ($item as $name => $inner) {
                        $item[$name] = self::value($inner, $field['fields'][$name], "{$where}, {$name}");
                    }

                    return $item;
                }, array_values($value));
        }

        $fail('unknown kind of setting.');
    }

    /**
     * A stored version as it can be worked on now. A library picture deleted since, or a picture address from another
     * site stored before those were refused, is emptied: the editor could not save the page with it.
     */
    public static function usable(array $page): array
    {
        $walk = function (array $blocks) use (&$walk): array {
            return array_map(function (array $block) use (&$walk) {
                foreach (BlockDefinitions::slots($block['type']) as $slot) {
                    $block['props'][$slot] = $walk($block['props'][$slot] ?? []);
                }
                if (in_array($block['type'], self::PICTURE_BLOCKS, true)) {
                    $media = $block['props']['media'] ?? null;
                    if ($media !== null && ! Media::whereKey($media)->exists()) {
                        $block['props']['media'] = null;
                    }
                    $src = $block['props']['src'] ?? '';
                    if ($src !== '' && ! self::onSite($src)) {
                        $block['props']['src'] = '';
                    }
                }

                return $block;
            }, $blocks);
        };
        $page['content'] = $walk($page['content'] ?? []);

        return $page;
    }

    private static function onSite(string $address): bool
    {
        return preg_match('#^/(?!/)[^\s\\\\]*$#', $address) === 1;
    }

    /**
     * The page as a visitor gets it: hidden blocks left out, Markdown replaced by its elements, library pictures
     * filled in. When strict (publishing), throws if a library picture lacks the details a published picture needs.
     */
    public static function prepare(array $page, bool $strict = true): array
    {
        $walk = function (array $blocks) use (&$walk, $strict): array {
            $out = [];
            foreach ($blocks as $block) {
                if (($block['props']['hidden'] ?? null) === 'yes') {
                    continue;
                }
                foreach (BlockDefinitions::slots($block['type']) as $slot) {
                    $block['props'][$slot] = $walk($block['props'][$slot] ?? []);
                }
                if ($block['type'] === 'RichText') {
                    $block['props']['tree'] = self::text((string) ($block['props']['markdown'] ?? ''), $strict);
                    unset($block['props']['markdown']);
                }
                if (in_array($block['type'], self::PICTURE_BLOCKS, true)) {
                    if (($block['props']['media'] ?? null) !== null) {
                        $block['props'] = self::libraryPicture($block['props'], $strict);
                    }
                    unset($block['props']['media']);
                }
                unset($block['props']['name']);
                $out[] = $block;
            }

            return $out;
        };

        return ['root' => ['props' => (object) []], 'content' => $walk($page['content'])];
    }

    /** The elements one text becomes, with the details of any library picture placed in it. */
    public static function text(string $markdown, bool $strict = false): array
    {
        return self::pictures(MarkdownTree::make($markdown), $strict);
    }

    private static function libraryPicture(array $props, bool $strict): array
    {
        $media = Media::find($props['media']);
        if (! $media) {
            if ($strict) {
                throw new ContentException('A picture on this page is no longer in the library.');
            }

            return $props;
        }
        if ($strict) {
            self::requireDetails($media);
        }

        return array_merge($props, [
            'src' => $media->url(),
            'srcSet' => $media->srcSet(),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->alt,
            'credit' => $media->creditLine(),
            'creditLabel' => $media->source_url ? 'Source' : '',
            'creditHref' => (string) $media->source_url,
        ]);
    }

    /** A library picture placed in text is published on the same terms as a picture block, with its credit. */
    private static function pictures(array $nodes, bool $strict): array
    {
        return array_map(function (array $node) use ($strict) {
            if (isset($node['children'])) {
                $node['children'] = self::pictures($node['children'], $strict);
            }
            if ($node['t'] !== 'img' || ! str_starts_with($node['src'], Media::URL_PREFIX)) {
                return $node;
            }
            $media = Media::findByUrl($node['src']);
            if (! $media) {
                if ($strict) {
                    throw new ContentException('A picture in the text is no longer in the library.');
                }

                return $node;
            }
            if ($strict) {
                self::requireDetails($media);
            }

            return array_merge($node, [
                'alt' => $media->alt !== '' ? $media->alt : $node['alt'],
                'srcSet' => $media->srcSet(),
                'width' => $media->width,
                'height' => $media->height,
                'credit' => $media->creditLine(),
                'creditHref' => (string) $media->source_url,
            ]);
        }, $nodes);
    }

    private static function requireDetails(Media $media): void
    {
        $missing = $media->missingDetails();
        if ($missing !== []) {
            throw new ContentException("The picture \"{$media->original_name}\" still needs: ".implode(', ', $missing).'.');
        }
    }
}
