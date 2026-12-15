<?php

namespace App\Support\Markets;

use Carbon\CarbonImmutable;

/**
 * What a market's seasons mean on a given day, and the days-and-hours line built from them.
 *
 * A season is {kind, label, from, to, days: [{day, opens, closes}]}. Kinds: `all_year` (no dates), `yearly` (from and to
 * are "MM-DD" and may cross New Year), `dated` (from and to are "YYYY-MM-DD") and `open` (no set dates). Dates are
 * compared as text. "In season" means inside a season, not open on that particular day of the week.
 */
class MarketSeasons
{
    public const KINDS = [
        'all_year' => 'All year',
        'yearly' => 'Same months each year',
        'dated' => 'Dates for one year',
        'open' => 'No set dates',
    ];

    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public const TIMEZONE = 'America/Los_Angeles';

    /** How far ahead a closed date is announced. */
    private const CLOSURE_DAYS = 14;

    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    /**
     * `in` a season; `unknown` when no dates are set; `upcoming` before a dated season; `out` between two years of a
     * repeating season; `ended` when only dated seasons exist and they are past.
     *
     * @param  list<array<string, mixed>>  $seasons
     */
    public static function state(array $seasons, string $today): string
    {
        $kinds = array_column($seasons, 'kind');
        foreach ($seasons as $season) {
            if (self::covers($season, $today)) {
                return 'in';
            }
        }
        if ($seasons === [] || in_array('open', $kinds, true)) {
            return 'unknown';
        }
        if (in_array('yearly', $kinds, true)) {
            return 'out';
        }
        foreach ($seasons as $season) {
            if (($season['from'] ?? '') > $today) {
                return 'upcoming';
            }
        }

        return 'ended';
    }

    /**
     * The sentence a visitor sees about the season, or null when there is nothing to say.
     *
     * @param  list<array<string, mixed>>  $seasons
     * @param  list<string>  $closedDates
     */
    public static function note(array $seasons, array $closedDates, string $today): ?string
    {
        $state = self::state($seasons, $today);

        if ($state === 'in' || $state === 'unknown') {
            return self::closureNote($closedDates, $today);
        }
        if ($state === 'ended') {
            $last = max(array_column($seasons, 'to'));
            $date = CarbonImmutable::parse($last);

            return "The {$date->year} season ended {$date->format('F j')}. Next season’s dates are not listed yet.";
        }

        $year = (int) substr($today, 0, 4);
        $starts = [];
        foreach ($seasons as $season) {
            if ($season['kind'] === 'yearly') {
                $next = substr($today, 5) < $season['from'] ? $year : $year + 1;
                $starts["{$next}-{$season['from']}"] = 'yearly';
            } elseif ($season['kind'] === 'dated' && $season['from'] > $today) {
                $starts[$season['from']] = 'dated';
            }
        }
        ksort($starts);
        $date = CarbonImmutable::parse(array_key_first($starts));

        return reset($starts) === 'yearly'
            ? "Out of season now. Usually opens {$date->format('F j')}."
            : "Season starts {$date->format('F j, Y')}.";
    }

    /** @param list<string> $closedDates */
    private static function closureNote(array $closedDates, string $today): ?string
    {
        $until = CarbonImmutable::parse($today)->addDays(self::CLOSURE_DAYS)->toDateString();
        $soon = array_values(array_filter($closedDates, fn (string $date) => $date >= $today && $date <= $until));
        if ($soon === []) {
            return null;
        }
        sort($soon);

        return 'Closed '.self::listed(array_map(fn (string $date) => CarbonImmutable::parse($date)->format('l, F j'), $soon)).'.';
    }

    /** @param array<string, mixed> $season */
    private static function covers(array $season, string $today): bool
    {
        $from = $season['from'] ?? '';
        $to = $season['to'] ?? '';
        $day = substr($today, 5);

        return match ($season['kind']) {
            'all_year' => true,
            'yearly' => $from <= $to ? ($day >= $from && $day <= $to) : ($day >= $from || $day <= $to),
            'dated' => $today >= $from && $today <= $to,
            default => false,
        };
    }

    /**
     * "Thursdays · 8 AM–Noon · Year-round". Seasons that share their days are written after the days once.
     *
     * @param  list<array<string, mixed>>  $seasons
     */
    public static function line(array $seasons): string
    {
        if ($seasons === []) {
            return '';
        }

        $parts = array_map(function (array $season) {
            // Days that open at different hours are written with their own hours, so a reader can tell which is which.
            $byHours = [];
            foreach ($season['days'] as $d) {
                $byHours[self::hours($d['opens'], $d['closes'])][] = $d['day'].'s';
            }
            $mixed = count($byHours) > 1;

            return [
                'days' => self::listed(array_values(array_unique(array_map(fn (array $d) => $d['day'].'s', $season['days'])))),
                'hours' => $mixed ? '' : (string) (array_key_first($byHours) ?? ''),
                'when' => self::when($season),
                'mixed' => $mixed
                    ? implode(', ', array_map(fn ($hours, $days) => self::listed(array_values(array_unique($days))).' '.$hours, array_keys($byHours), $byHours))
                    : null,
            ];
        }, $seasons);

        $sameDays = count(array_unique(array_column($parts, 'days'))) === 1 && array_filter(array_column($parts, 'mixed')) === [];
        if ($sameDays) {
            $rest = array_map(fn (array $p) => implode(count($parts) > 1 ? ' ' : ' · ', array_filter([$p['hours'], $p['when']])), $parts);

            return implode(' · ', [$parts[0]['days'], ...$rest]);
        }

        return implode('; ', array_map(fn (array $p) => implode(' · ', array_filter([$p['mixed'] ?? $p['days'], $p['hours'], $p['when']])), $parts));
    }

    /**
     * Seasons that give two sets of hours for the same weekday on the same dates.
     *
     * @param  list<array<string, mixed>>  $seasons
     * @return list<string>
     */
    public static function warnings(array $seasons): array
    {
        $warnings = [];
        foreach ($seasons as $i => $a) {
            foreach ($seasons as $j => $b) {
                if ($j <= $i || array_intersect(array_column($a['days'], 'day'), array_column($b['days'], 'day')) === [] || ! self::overlap($a, $b)) {
                    continue;
                }
                $warnings[] = 'Seasons '.($i + 1).' and '.($j + 1).' cover some of the same dates on the same day of the week.';
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function overlap(array $a, array $b): bool
    {
        if ($a['kind'] === 'open' || $b['kind'] === 'open') {
            return false;
        }
        if ($a['kind'] === 'dated' && $b['kind'] === 'dated') {
            return $a['from'] <= $b['to'] && $b['from'] <= $a['to'];
        }
        // Otherwise try each day of a year; a dated season stands for its own days.
        $dated = $a['kind'] === 'dated' ? $a : ($b['kind'] === 'dated' ? $b : null);
        $day = CarbonImmutable::parse($dated['from'] ?? '2028-01-01');
        $end = CarbonImmutable::parse($dated['to'] ?? '2028-12-31');
        for (; $day <= $end; $day = $day->addDay()) {
            if (self::covers($a, $day->toDateString()) && self::covers($b, $day->toDateString())) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $season */
    private static function when(array $season): string
    {
        if ($season['kind'] === 'all_year') {
            return 'Year-round';
        }
        if ($season['kind'] === 'open') {
            return '';
        }

        $dated = $season['kind'] === 'dated';
        // A leap year, so that 02-29 is a date.
        $from = CarbonImmutable::parse($dated ? $season['from'] : '2028-'.$season['from']);
        $to = CarbonImmutable::parse($dated ? $season['to'] : '2028-'.$season['to']);

        if ($dated) {
            return $from->year === $to->year
                ? "{$from->format('F j')}–{$to->format('F j, Y')}"
                : "{$from->format('F j, Y')}–{$to->format('F j, Y')}";
        }
        $wholeMonths = $from->day === 1 && ($to->day === $to->daysInMonth || ($to->month === 2 && $to->day === 28));

        return $wholeMonths ? "{$from->format('F')}–{$to->format('F')}" : "{$from->format('F j')}–{$to->format('F j')}";
    }

    private static function hours(string $opens, string $closes): string
    {
        $clock = function (string $time): array {
            [$hour, $minute] = array_map('intval', explode(':', $time));
            if ($hour === 12 && $minute === 0) {
                return ['Noon', ''];
            }

            return [(($hour + 11) % 12 + 1).($minute ? sprintf(':%02d', $minute) : ''), $hour < 12 ? 'AM' : 'PM'];
        };

        [$from, $fromHalf] = $clock($opens);
        [$to, $toHalf] = $clock($closes);
        if ($fromHalf !== '' && $fromHalf !== $toHalf) {
            $from .= " {$fromHalf}";
        }

        return trim("{$from}–{$to} {$toHalf}");
    }

    /** @param list<string> $items */
    private static function listed(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' and '.$last;
    }
}
