<?php

namespace App\Support\Details;

/** The kinds of record that have a reminder. A new kind is a class that implements DetailKind, added here. */
class Kinds
{
    /** @return array<string, DetailKind> */
    public static function all(): array
    {
        return collect([new MarketKind])->keyBy(fn (DetailKind $kind) => $kind->key())->all();
    }

    public static function get(string $key): ?DetailKind
    {
        return self::all()[$key] ?? null;
    }
}
