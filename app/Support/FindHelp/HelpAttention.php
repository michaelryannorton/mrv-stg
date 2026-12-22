<?php

namespace App\Support\FindHelp;

use App\Models\HelpResource;
use Carbon\CarbonImmutable;

/** What an editor should look at on a Find Help record: the reasons shown beside it on the list. */
class HelpAttention
{
    /** A confirmation older than this is listed as needing attention. */
    public const STALE_DAYS = 180;

    /** @return list<string> */
    public static function reasons(HelpResource $r, ?string $today = null): array
    {
        if (in_array($r->status, ['hold', 'closed'], true)) {
            return [];
        }
        $reasons = [];
        $evidence = $r->evidence ?? [];
        if (($evidence['source'] ?? '') === 'failed') {
            $reasons[] = 'Source page did not load';
        }
        if (($evidence['link'] ?? '') === 'failed') {
            $reasons[] = 'Provider link did not load';
        }
        if (($evidence['phone'] ?? '') === 'no_match') {
            $reasons[] = 'Phone not found in the source';
        }
        if (($evidence['address'] ?? '') === 'no_match') {
            $reasons[] = 'Address not found in the source';
        }
        if (trim($r->phone) === '' && trim($r->cta_url) === '') {
            $reasons[] = 'No phone or link';
        }
        if ($r->status === 'ready' && $r->confirmed_on !== null) {
            $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays(self::STALE_DAYS)->toDateString();
            if ($r->confirmed_on->toDateString() < $stale) {
                $reasons[] = 'Confirmed over '.self::STALE_DAYS.' days ago';
            }
        }

        return $reasons;
    }
}
