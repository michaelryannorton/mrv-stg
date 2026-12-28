<?php

namespace App\Support\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the Overview and Compare Towns need from the daily weather of the 36 communities, worked out here so that a page does not
 * load every day of every town: usual values by month, days a year past a mark, each month since 2017 against its usual, four
 * records, and the usual high and low of each date.
 *
 * "Usual" follows the rules of Weather by Town (resources/js/lib/mrv/town/days.ts), so that the pages agree: the years that are
 * over, from 2017; and for a date, the middle value of the days within a week either side of it, smoothed over the same two weeks.
 * Highs and lows are corrected (TemperatureCorrection). The answer is kept for six hours; after that a visitor gets the kept one
 * while a new one is worked out behind it.
 */
class ValleySummary
{
    private const FIRST = '2017-01-01';

    /** February as it is on average. */
    private const MONTH_DAYS = [31, 28.25, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

    private const MONTH_STARTS = [0, 31, 60, 91, 121, 152, 182, 213, 244, 274, 305, 335];

    /** @return array{page: array<string, mixed>|null, usual: array<int, array{hi: list<int|null>, lo: list<int|null>}>} */
    public function read(): array
    {
        return Cache::flexible('weather.valley:2', [6 * 3600, 48 * 3600], fn () => $this->work());
    }

    /** The place of a date in the calendar, 0 to 365; February 29 has its own in every year. */
    public static function slot(string $date): int
    {
        return self::MONTH_STARTS[(int) substr($date, 5, 2) - 1] + (int) substr($date, 8, 2) - 1;
    }

    private function work(): array
    {
        $db = DB::connection('weather');
        $known = json_decode((string) file_get_contents(resource_path('data/weather/valley-towns.json')), true, flags: JSON_THROW_ON_ERROR)['towns'];
        $places = $db->table('cities')->whereIn('id', array_keys($known))->orderBy('name')->get(['id', 'name', 'latitude', 'longitude']);
        $last = (string) $db->table('weather_daily')->whereIn('city_id', array_keys($known))->whereNotNull('temp_max_f')->max('date');
        if ($places->isEmpty() || $last < '2018') {
            return ['page' => null, 'usual' => []]; // not one complete year
        }
        $lastYear = (int) substr($last, 0, 4);
        $years = $lastYear - 2017;
        $correction = TemperatureCorrection::load();
        $towns = $usual = $off = [];
        $records = ['hot' => null, 'cold' => null, 'wet' => null, 'gust' => null];

        foreach ($places as $place) {
            $by = array_fill(0, 12, ['hi' => [], 'lo' => [], 'mid' => [], 'rain' => 0.0, 'gust' => 0, 'sky' => 0, 'clear' => 0]);
            $on = array_fill(0, 366, []);
            $year = ['hot' => 0, 'cold' => 0, 'inches' => 0.0, 'windy' => 0];
            $mids = [];
            $rows = $db->table('weather_daily')->where('city_id', $place->id)->where('date', '>=', self::FIRST)->orderBy('date')
                ->select(['city_id', 'date', 'temp_max_f', 'temp_min_f', 'precipitation_in', 'wind_gust_max_mph', 'cloud_cover_avg_pct'])->cursor();
            foreach ($rows as $row) {
                $correction->row($row);
                $date = substr((string) $row->date, 0, 10);
                [$hi, $lo, $rain, $gust] = array_map(fn ($v) => $v === null ? null : (float) $v, [$row->temp_max_f, $row->temp_min_f, $row->precipitation_in, $row->wind_gust_max_mph]);
                foreach (['hot' => $hi, 'cold' => $lo === null ? null : -$lo, 'wet' => $rain, 'gust' => $gust] as $kind => $v) {
                    if ($v !== null && ($records[$kind] === null || $v > $records[$kind]['v'])) {
                        $records[$kind] = ['v' => $v, 'date' => $date, 'towns' => [$place->name]];
                    } elseif ($v !== null && $v === $records[$kind]['v'] && $date === $records[$kind]['date']) {
                        $records[$kind]['towns'][] = $place->name; // neighbors can share a value
                    }
                }
                $month = (int) substr($date, 5, 2) - 1;
                $both = $hi !== null && $lo !== null;
                if ($both) {
                    $mids[$date] = ($hi + $lo) / 2;
                }
                if ((int) substr($date, 0, 4) === $lastYear) {
                    continue; // a year that is not over says nothing about what is usual
                }
                if ($both) {
                    $on[self::slot($date)][] = [$hi, $lo];
                    $by[$month]['hi'][] = $hi;
                    $by[$month]['lo'][] = $lo;
                    $by[$month]['mid'][] = ($hi + $lo) / 2;
                }
                $by[$month]['rain'] += $rain ?? 0;
                $by[$month]['gust'] += ($gust ?? 0) >= 30 ? 1 : 0;
                if ($row->cloud_cover_avg_pct !== null) { // some days have no cloud cover, so clear days are a share of those that do
                    $by[$month]['sky']++;
                    $by[$month]['clear'] += (float) $row->cloud_cover_avg_pct < 30 && ($rain ?? 0) < 0.01 ? 1 : 0;
                }
                $year['hot'] += $hi !== null && $hi >= 100 ? 1 : 0;
                $year['cold'] += $lo !== null && $lo <= 32 ? 1 : 0;
                $year['inches'] += $rain ?? 0;
                $year['windy'] += ($gust ?? 0) >= 40 ? 1 : 0;
            }
            if (in_array([], array_column($by, 'mid'), true)) {
                continue; // too few days to say what is usual
            }
            $middle = array_map(fn (array $m) => self::median($m['mid']), $by);
            foreach ($mids as $date => $mid) {
                $off[substr($date, 0, 7)][substr($date, 8, 2)][] = $mid - $middle[(int) substr($date, 5, 2) - 1];
            }
            $usual[$place->id] = ['hi' => self::byDate($on, 0), 'lo' => self::byDate($on, 1)];
            $towns[] = [
                'id' => (int) $place->id, 'name' => $place->name, 'lat' => (float) $place->latitude, 'lon' => (float) $place->longitude,
                'ft' => $known[$place->id]['ft'], 'group' => $known[$place->id]['group'],
                'hi' => array_map(fn (array $m) => round(self::median($m['hi']), 2), $by),
                'lo' => array_map(fn (array $m) => round(self::median($m['lo']), 2), $by),
                'rain' => array_map(fn (array $m) => round($m['rain'] / $years, 2), $by),
                'gust' => array_map(fn (array $m) => round($m['gust'] / $years, 1), $by),
                'hot' => (int) round($year['hot'] / $years), 'cold' => (int) round($year['cold'] / $years),
                'inches' => round($year['inches'] / $years, 1), 'windy' => (int) round($year['windy'] / $years),
                'clear' => array_sum(array_column($by, 'sky')) // null where cloud cover is not known at all
                    ? (int) round(array_sum(array_map(fn (array $m, float $days) => $m['sky'] ? $m['clear'] / $m['sky'] * $days : 0, $by, self::MONTH_DAYS)))
                    : null,
            ];
        }
        if (! $towns) {
            return ['page' => null, 'usual' => []];
        }

        // A month's figure is the average of its days, and a day's the average of the towns. The month under way is left out.
        ksort($off);
        $months = [];
        foreach ($off as $month => $days) {
            if (count($days) >= 28) {
                $months[$month] = round(self::mean(array_map(self::mean(...), $days)), 1);
            }
        }
        if ($records['cold']) {
            $records['cold']['v'] = -$records['cold']['v'];
        }

        return [
            'page' => ['span' => $years > 1 ? '2017 to '.($lastYear - 1) : '2017', 'last' => substr($last, 0, 10), 'towns' => $towns, 'months' => $months, 'records' => array_filter($records)],
            'usual' => $usual,
        ];
    }

    /**
     * @param  array<int, list<array{0: float, 1: float}>>  $on  the high and low of each day, by its place in the calendar
     * @return list<int|null>
     */
    private static function byDate(array $on, int $which): array
    {
        $middle = [];
        for ($s = 0; $s < 366; $s++) {
            $near = [];
            for ($k = -7; $k <= 7; $k++) {
                foreach ($on[($s + $k + 366) % 366] as $day) {
                    $near[] = $day[$which];
                }
            }
            $middle[] = $near ? self::median($near) : null;
        }
        $out = [];
        for ($s = 0; $s < 366; $s++) {
            $near = array_map(fn (int $k) => $middle[($s + $k + 366) % 366], range(-7, 7));
            $out[] = in_array(null, $near, true) ? null : (int) round(self::mean($near));
        }

        return $out;
    }

    /** @param  non-empty-list<float>  $values */
    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);

        return $n % 2 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }

    /** @param  non-empty-array<float>  $values */
    private static function mean(array $values): float
    {
        return array_sum($values) / count($values);
    }
}
