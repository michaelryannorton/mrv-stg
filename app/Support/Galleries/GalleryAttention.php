<?php

namespace App\Support\Galleries;

use App\Models\Gallery;
use Carbon\CarbonImmutable;

/** What an editor should look at on a gallery record: the reasons shown beside it on the list. */
class GalleryAttention
{
    /** A record not checked for this long is listed as needing attention, as on the Museums screen. */
    public const STALE_DAYS = 90;

    /** @return list<string> */
    public static function reasons(Gallery $g, ?string $today = null): array
    {
        $showable = in_array($g->state, GalleryDirectory::SHOWABLE_STATES, true);
        $reasons = [];
        if ($g->is_hidden && ! $showable) {
            return $reasons;
        }
        $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays(self::STALE_DAYS)->toDateString();
        if ($g->checked_on === null) {
            $reasons[] = 'Never checked';
        } elseif ($g->checked_on->toDateString() < $stale) {
            $reasons[] = 'Not checked for '.self::STALE_DAYS.' days';
        }
        if ($g->needs_check) {
            $reasons[] = 'Details not confirmed';
        }
        if (! $g->is_hidden && trim((string) $g->summary) === '') {
            $reasons[] = 'No visitor wording';
        }
        if (! $g->is_hidden && ! $showable) {
            $reasons[] = 'Never shown, though not hidden';
        }

        return $reasons;
    }
}
