<?php

namespace App\Support\Listings;

use App\Models\Listing;
use Carbon\CarbonImmutable;

/** What an editor should look at on a listed place: the reasons shown beside it on the list. */
class ListingAttention
{
    /** A record not checked for this long is listed as needing attention, as on the Farmers Markets screen. */
    public const STALE_DAYS = 90;

    /** @return list<string> */
    public static function reasons(Listing $l, ?string $today = null): array
    {
        $reasons = [];
        $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays(self::STALE_DAYS)->toDateString();
        if ($l->checked_on === null) {
            $reasons[] = 'Never checked';
        } elseif ($l->checked_on->toDateString() < $stale) {
            $reasons[] = 'Not checked for '.self::STALE_DAYS.' days';
        }
        if ($l->needs_check) {
            $reasons[] = 'Details not confirmed';
        }
        if ($l->pictures->isEmpty()) {
            $reasons[] = 'No picture';
        } elseif (! $l->pictures->contains(fn ($p) => $p->isShown())) {
            $reasons[] = 'No approved picture';
        } elseif (! $l->pictures->contains(fn ($p) => $p->is_main)) {
            $reasons[] = 'No card picture';
        }
        if ($l->pictures->contains(fn ($p) => ! $p->isShown())) {
            $reasons[] = 'Picture rights not cleared';
        }
        if ($l->latitude === null && in_array($l->visit_mode, ListingDirectory::MAP_MODES, true)) {
            $reasons[] = 'No map point';
        }
        if (trim($l->summary) === '') {
            $reasons[] = 'No summary';
        }

        return $reasons;
    }
}
