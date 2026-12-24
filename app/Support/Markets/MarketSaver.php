<?php

namespace App\Support\Markets;

use App\Models\Market;
use App\Services\Places\Geocoder;
use App\Support\Collections\Revisions;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks and stores a market form. Editors may change every field. A market's manager may not change what stays with
 * editors: internal notes, the "Verify before visiting" flag and its reason, and the date last
 * checked (which has its own button). Whether a market is on the page is decided by review (Public), not by this form. Those fields are left out of the checks and of what is stored, whatever is sent.
 */
class MarketSaver
{
    /** What a manager cannot change. */
    public const EDITORS_ONLY = ['internal_notes', 'needs_check', 'check_note', 'checked_on'];

    public function __construct(private Geocoder $geocoder) {}

    /**
     * Saves the market, adding it when it is new (editors only). The second part is a message about a map point that
     * could not be found, or null.
     *
     * @return array{0: Market, 1: ?string}
     */
    public function save(Request $request, Market $market, bool $manager = false): array
    {
        $request->merge(MarketForm::withSchemes($request->only('website', 'links')));

        $rules = $manager ? Arr::except(MarketForm::rules(), self::EDITORS_ONLY) : MarketForm::rules();
        $validator = Validator::make($request->all(), $rules, MarketForm::messages());
        $validator->after(MarketForm::check(...));
        $data = $validator->validate();

        $new = ! $market->exists;
        $record = MarketForm::record($data, $new ? null : $market);
        if ($manager) {
            $record = Arr::except($record, self::EDITORS_ONLY);
        }
        [$latitude, $longitude] = $this->point($data, $record, $market);
        $problem = null;

        if ($latitude === null && $record['address'] !== '') {
            // When the address cannot be looked up, a point the market already had stays: a pin a little off is better on
            // the public map than none, and the message tells the person to check it.
            $kept = ! $new && $market->latitude !== null && $market->longitude !== null ? [$market->latitude, $market->longitude] : null;
            $address = stripos($record['address'], $record['city']) === false ? "{$record['address']}, {$record['city']}, CA" : $record['address'];
            try {
                $found = $this->geocoder->locate($address);
                if ($found === null) {
                    [$latitude, $longitude] = $kept ?? [null, null];
                    $problem = $kept !== null
                        ? 'Saved. The map point was not updated: the address was not found, so the old point is still used. Correct the address, or type the latitude and longitude.'
                        : 'Saved, with no map point: the address was not found. Correct it, or type the latitude and longitude.';
                } else {
                    [$latitude, $longitude] = [$found['latitude'], $found['longitude']];
                }
            } catch (Throwable $e) {
                report($e);
                [$latitude, $longitude] = $kept ?? [null, null];
                $problem = $kept !== null
                    ? 'Saved. The map point was not updated: the address lookup is not working, so the old point is still used. Check where the pin is, or type the latitude and longitude.'
                    : 'Saved, with no map point: the address lookup is not working. Type the latitude and longitude.';
            }
        }

        if ($new) {
            $record['slug'] = $this->slug($record['name'], $record['city']);
        }
        $values = [...$record, 'latitude' => $latitude, 'longitude' => $longitude, 'updated_by' => $request->user()->id];
        if ($new) {
            // A new market starts In progress and is not on the page until an administrator makes it Public.
            $market->fill([...$values, 'review_state' => 'in_progress'])->save();
            Revisions::record($market, 'created', $request->user());
        } else {
            // A manager's save is a history line too, so an administrator sees it under "Changed since made Public".
            Revisions::save($market, $values, $request->user());
        }

        return [$market, $problem];
    }

    /**
     * The typed point, or none when the address changed and the old point was left in place.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $record
     * @return array{0: ?float, 1: ?float}
     */
    private function point(array $data, array $record, Market $market): array
    {
        $latitude = isset($data['latitude']) ? round((float) $data['latitude'], 8) : null;
        $longitude = isset($data['longitude']) ? round((float) $data['longitude'], 8) : null;

        $moved = $market->exists && $record['address'] !== $market->address;
        $same = $latitude === ($market->latitude === null ? null : round($market->latitude, 8))
            && $longitude === ($market->longitude === null ? null : round($market->longitude, 8));

        return $moved && $same ? [null, null] : [$latitude, $longitude];
    }

    private function slug(string $name, string $city): string
    {
        $base = Str::limit(Str::slug("{$name} {$city}"), 100, '') ?: 'market';
        $slug = $base;
        for ($n = 2; Market::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
