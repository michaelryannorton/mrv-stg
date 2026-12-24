<?php

namespace App\Support\Art;

use App\Models\Artwork;
use Carbon\CarbonImmutable;

/** What an editor should look at on an artwork: the reasons shown beside it on the list. */
class ArtworkAttention
{
    /** A record not checked for this long is listed as needing attention, as on the other collections. */
    public const STALE_DAYS = 90;

    /** @return list<string> */
    public static function reasons(Artwork $work, ?string $today = null): array
    {
        $reasons = [];
        $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays(self::STALE_DAYS)->toDateString();
        if ($work->checked_on === null) {
            $reasons[] = 'Never checked';
        } elseif ($work->checked_on->toDateString() < $stale) {
            $reasons[] = 'Not checked for '.self::STALE_DAYS.' days';
        }
        if (trim((string) $work->description) === '') {
            $reasons[] = 'No description';
        }
        if (count($work->sources ?? []) === 0) {
            $reasons[] = 'No source page';
        }
        if (trim((string) $work->address) === '' && ($work->latitude === null || $work->longitude === null)) {
            $reasons[] = 'No address or map point';
        }
        if ($work->pictures->isEmpty()) {
            $reasons[] = 'No picture';
        } elseif (! $work->pictures->contains(fn ($p) => $p->isShown())) {
            $reasons[] = 'No approved picture';
        }
        if ($work->pictures->contains(fn ($p) => ! $p->isShown())) {
            $reasons[] = 'Picture rights not cleared';
        }

        return $reasons;
    }
}
