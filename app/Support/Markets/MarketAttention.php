<?php

namespace App\Support\Markets;

use App\Models\Market;
use Carbon\CarbonImmutable;

/** What a market needs from the people who look after it: the same rules on the editors' list and the managers' list. */
class MarketAttention
{
    /** A record not confirmed for this long is listed as needing attention. */
    public const STALE_DAYS = 90;

    public const STATES = [
        'in' => 'In season',
        'out' => 'Out of season',
        'ended' => 'Season ended',
        'upcoming' => 'Season not started',
        'unknown' => 'No set dates',
    ];

    /** The day before which a check counts as old, for the date given. */
    public static function staleBefore(string $today): string
    {
        return CarbonImmutable::parse($today)->subDays(self::STALE_DAYS)->toDateString();
    }

    /** @return array{id: int, name: string, city: string, line: string, season: string, checked: string, hidden: bool, attention: list<string>} */
    public static function row(Market $market, string $today, string $stale): array
    {
        $state = MarketSeasons::state($market->seasons, $today);
        $checked = $market->checked_on?->toDateString();

        return [
            'id' => $market->id,
            'name' => $market->name,
            'city' => $market->city,
            'line' => $market->schedule_text !== '' ? $market->schedule_text : MarketSeasons::line($market->seasons),
            'season' => self::STATES[$state],
            'checked' => $checked ? CarbonImmutable::parse($checked)->format('M j, Y') : 'Never',
            'hidden' => $market->is_hidden,
            'attention' => $market->is_hidden ? [] : array_values(array_filter([
                $state === 'ended' ? 'Season ended' : null,
                $market->needs_check ? 'Flagged' : null,
                $checked === null || $checked < $stale ? 'Not checked for '.self::STALE_DAYS.' days' : null,
                $market->latitude === null ? 'No map point' : null,
            ])),
        ];
    }
}
