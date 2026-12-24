<?php

namespace App\Support\Listings;

use App\Models\Listing;
use App\Services\Places\Geocoder;
use App\Support\Collections\Revisions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks and stores a listing's edit form. A map point typed by the editor is kept as typed (source "staff"). When the
 * address changed and no new point was typed, the address is looked up; if that fails the old point stays and the
 * message says so.
 */
class ListingSaver
{
    public function __construct(private Geocoder $geocoder) {}

    /**
     * Saves the listing, adding it when it is new. The second part is a message about a map point that could not be
     * found, or null.
     *
     * @return array{0: Listing, 1: ?string}
     */
    public function save(Request $request, Listing $listing): array
    {
        $request->merge(ListingForm::withSchemes($request->only('sources')));
        $data = Validator::make($request->all(), ListingForm::rules(), ListingForm::messages())->validate();

        $new = ! $listing->exists;
        $record = ListingForm::record($data);
        $problem = null;

        $typedLat = isset($data['latitude']) ? round((float) $data['latitude'], 6) : null;
        $typedLon = isset($data['longitude']) ? round((float) $data['longitude'], 6) : null;
        $sameAsBefore = ! $new && $typedLat === ($listing->latitude === null ? null : round($listing->latitude, 6))
            && $typedLon === ($listing->longitude === null ? null : round($listing->longitude, 6));
        $addressChanged = ! $new && $record['street_address'] !== $listing->street_address;

        [$latitude, $longitude, $source] = [$typedLat, $typedLon, $typedLat === null ? '' : ($sameAsBefore ? $listing->coordinate_source : 'staff')];

        if (($typedLat === null || ($addressChanged && $sameAsBefore)) && $record['street_address'] !== '') {
            $kept = ! $new && $listing->latitude !== null ? [$listing->latitude, $listing->longitude, $listing->coordinate_source] : [null, null, ''];
            $address = stripos($record['street_address'], $record['community']) === false
                ? "{$record['street_address']}, {$record['community']}, CA" : $record['street_address'];
            try {
                $found = $this->geocoder->locate($address);
                if ($found === null) {
                    [$latitude, $longitude, $source] = $kept;
                    $problem = $kept[0] !== null
                        ? 'Saved. The map point was not updated: the address was not found, so the old point is still used. Correct the address, or type the latitude and longitude.'
                        : 'Saved, with no map point: the address was not found. Correct it, or type the latitude and longitude.';
                } else {
                    [$latitude, $longitude, $source] = [$found['latitude'], $found['longitude'], $this->geocoder->name()];
                }
            } catch (Throwable $e) {
                report($e);
                [$latitude, $longitude, $source] = $kept;
                $problem = 'Saved. The address lookup is not working, so the map point was not updated. Type the latitude and longitude if it is wrong.';
            }
        }

        if ($new) {
            $record['collection'] = Listing::MUSEUMS;
            $record['slug'] = $this->slug($record['name'], $record['community']);
        }
        $values = [...$record, 'latitude' => $latitude, 'longitude' => $longitude, 'coordinate_source' => $source, 'updated_by' => $request->user()->id];
        if ($new) {
            // A new record starts In progress and is not on the page until an administrator makes it Public.
            $listing->fill([...$values, 'review_state' => 'in_progress'])->save();
            Revisions::record($listing, 'created', $request->user());
        } else {
            Revisions::save($listing, $values, $request->user());
        }

        return [$listing, $problem];
    }

    private function slug(string $name, string $community): string
    {
        $base = Str::limit(Str::slug("{$name} {$community}") ?: 'museum', 100, '');
        $slug = $base;
        for ($n = 2; Listing::where('collection', Listing::MUSEUMS)->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
