<?php

namespace App\Support\FindHelp;

/**
 * The needs people look for help with: 19 groups and the 74 kinds of help inside them, from resources/data/help/categories.json
 * (the research's category schema). A record carries the ids of the kinds that fit it (FOOD.PANTRY); a group's own id is also valid.
 */
class HelpCategories
{
    /** @var list<array{id: string, parent: string, label: string, definition: string}>|null */
    private static ?array $all = null;

    /** @return list<array{id: string, parent: string, label: string, definition: string}> */
    public static function all(): array
    {
        if (self::$all === null) {
            $rows = json_decode((string) file_get_contents(resource_path('data/help/categories.json')), true);
            self::$all = is_array($rows) ? array_values($rows) : [];
        }

        return self::$all;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_column(self::all(), 'id');
    }

    public static function label(string $id): ?string
    {
        foreach (self::all() as $category) {
            if ($category['id'] === $id) {
                return $category['label'];
            }
        }

        return null;
    }

    /**
     * Each group with its kinds, in the file's order.
     *
     * @return list<array{id: string, label: string, definition: string, children: list<array{id: string, label: string}>}>
     */
    public static function tree(): array
    {
        $tree = [];
        foreach (self::all() as $category) {
            if ($category['parent'] === '') {
                $tree[$category['id']] = ['id' => $category['id'], 'label' => $category['label'], 'definition' => $category['definition'], 'children' => []];
            }
        }
        foreach (self::all() as $category) {
            if ($category['parent'] !== '' && isset($tree[$category['parent']])) {
                $tree[$category['parent']]['children'][] = ['id' => $category['id'], 'label' => $category['label']];
            }
        }

        return array_values($tree);
    }
}
