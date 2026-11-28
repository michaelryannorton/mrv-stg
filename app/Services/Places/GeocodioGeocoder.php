<?php

namespace App\Services\Places;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Geocodio (decided 2026-11-28: the Census geocoder refuses the production server). Only a place's
 * address is sent. The key goes in a request header, never in the address of the request, so it does
 * not appear in error messages or access logs. No message made here contains it.
 *
 * Geocodio answers an address it cannot find with the middle of the town, ZIP code or county. Those
 * are not a place's position and are treated as not known.
 */
class GeocodioGeocoder implements Geocoder
{
    private const URL = 'https://api.geocod.io/v2.1/geocode';

    /** Answers that point at the building or its place along the street. */
    private const PLACE_TYPES = ['rooftop', 'point', 'range_interpolation', 'nearest_rooftop_match'];

    /** Geocodio's own advice: scores of 0.8 and above are generally reliable. */
    private const MIN_ACCURACY = 0.8;

    public function __construct(private readonly ?string $key) {}

    public function name(): string
    {
        return 'geocodio';
    }

    public function locate(string $address): ?array
    {
        $best = $this->best($address);

        if ($best === null || ! self::usable($best)) {
            return null;
        }

        $formatted = $best['formatted_address'] ?? null;

        return [
            'latitude' => round((float) $best['location']['lat'], 6),
            'longitude' => round((float) $best['location']['lng'], 6),
            'matched_address' => is_string($formatted) ? mb_substr($formatted, 0, 250) : null,
        ];
    }

    /** Whether an answer is close enough to the address to be put on a map. */
    public static function usable(array $result): bool
    {
        return isset($result['location']['lat'], $result['location']['lng'])
            && in_array($result['accuracy_type'] ?? null, self::PLACE_TYPES, true)
            && (float) ($result['accuracy'] ?? 0) >= self::MIN_ACCURACY;
    }

    /**
     * Geocodio's first answer as sent, usable or not; null when it has none.
     *
     * @throws RuntimeException
     */
    public function best(string $address): ?array
    {
        if ($this->key === null || $this->key === '') {
            throw new RuntimeException('The Geocodio key is not set.');
        }

        $response = Http::timeout(30)->withToken($this->key)->get(self::URL, ['q' => $address, 'country' => 'US', 'limit' => 1]);

        // 422: Geocodio cannot read this address. Asking again with the same text would not help.
        if ($response->status() === 422) {
            return null;
        }

        // 403 is a refused key or a reached daily limit; 429 too many at once.
        if (! $response->successful()) {
            throw new RuntimeException("Geocoder failed with HTTP {$response->status()}");
        }

        $results = $response->json('results');

        if (! is_array($results)) {
            throw new RuntimeException('Geocoder answered without a result.');
        }

        return $results[0] ?? null;
    }
}
