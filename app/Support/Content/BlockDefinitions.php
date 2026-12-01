<?php

namespace App\Support\Content;

/**
 * The block types a page may be made of, from resources/content/blocks.json. The page renderer reads the same file.
 * A block type's version goes up when its saved settings change shape, so that older saved pages can be brought up to date.
 */
class BlockDefinitions
{
    private static ?array $all = null;

    /** @return array<string, array{version: int, fields: array<string, array<string, mixed>>}> */
    public static function all(): array
    {
        return self::$all ??= json_decode(file_get_contents(resource_path('content/blocks.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> The settings of a block type that hold further blocks. */
    public static function slots(string $type): array
    {
        return array_keys(array_filter(self::all()[$type]['fields'] ?? [], fn ($field) => $field['type'] === 'slot'));
    }

    /** @return array<string, int> */
    public static function versions(): array
    {
        return array_map(fn ($block) => $block['version'], self::all());
    }
}
