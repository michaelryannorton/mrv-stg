<?php

namespace App\Support\Outdoors;

use App\Models\Outing;
use Carbon\CarbonImmutable;

/** What an editor should look at on an outdoor place: the reasons shown beside it on the list. */
class OutingAttention
{
    /** A record not checked for this long is listed as needing attention, as on the Museums screen. */
    public const STALE_DAYS = 90;

    /** @return list<string> */
    public static function reasons(Outing $o, ?string $today = null): array
    {
        $reasons = [];
        $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays(self::STALE_DAYS)->toDateString();
        if ($o->checked_on === null) {
            $reasons[] = 'Never checked';
        } elseif ($o->checked_on->toDateString() < $stale) {
            $reasons[] = 'Not checked for '.self::STALE_DAYS.' days';
        }
        if ($o->needs_check) {
            $reasons[] = 'Details not confirmed';
        }
        if (trim((string) $o->summary) === '') {
            $reasons[] = 'No visitor wording';
        }
        if ($o->access === 'hold' && ! $o->is_hidden) {
            $reasons[] = 'On hold but not hidden';
        }

        return $reasons;
    }
}
