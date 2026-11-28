<?php

namespace App\Services\Places;

use RuntimeException;

/** A service that turns a street address into coordinates. Only a place's address is sent. */
interface Geocoder
{
    /** The name recorded in place_lookups.provider. */
    public function name(): string;

    /**
     * @return array{latitude: float, longitude: float, matched_address: ?string}|null null when the
     *                                                                                 address is not known to the service
     *
     * @throws RuntimeException when the service could not be asked; the caller stops or retries later
     */
    public function locate(string $address): ?array;
}
