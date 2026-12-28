<?php

namespace App\Services\Ingestion;

use App\Services\Places\FeedFacts;

/**
 * Whether two source payloads say the same thing. EventIngestor uses it to write a record only when an
 * item changed, and ingest:prune-source-records uses it to find repeats, so the two cannot disagree.
 */
final class PayloadComparison
{
    /**
     * A missing payload is never the same as anything. Key order is ignored (MySQL's JSON type stores
     * keys in its own order); values are compared strictly, in the form they take once stored.
     *
     * @param  array<array-key, mixed>|null  $a
     * @param  array<array-key, mixed>|null  $b
     */
    public static function same(?array $a, ?array $b): bool
    {
        return $a !== null && $b !== null && self::stored($a) === self::stored($b);
    }

    /**
     * Whether two versions of an item's full text (source_records.raw_text) say the same about its place, cost and
     * audience, which are read from the text and not from the payload. Anything else that differs in the text, such as
     * a feed's running count of its categories, is not a change to the item. A missing text says nothing either way.
     */
    public static function sameFacts(string $collector, ?string $a, ?string $locationA, ?string $b, ?string $locationB): bool
    {
        return $a === null || $b === null || $a === $b
            || FeedFacts::from($collector, $a, $locationA) === FeedFacts::from($collector, $b, $locationB);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private static function stored(array $payload): array
    {
        return self::sorted(json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        ksort($value);

        return array_map(fn (mixed $v) => is_array($v) ? self::sorted($v) : $v, $value);
    }
}
