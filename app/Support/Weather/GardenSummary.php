<?php

namespace App\Support\Weather;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What Garden & Grow needs for one of the 36 communities, worked out here so that the page does not load every day: the nights with
 * frost risk in each year, the winter cold fruit trees count, and the usual high, topsoil warmth, water use and rain of each date.
 *
 * The years are those that are over, from 2017, as on the other weather pages. Highs and lows are corrected
 * (TemperatureCorrection); soil, water use and rain are the model's own. The soils come from resources/data/weather/soil-towns.json,
 * written by scripts/weather/export_soil_towns.py in the project folder. The answer is kept for six hours; after that a visitor
 * gets the kept one while a new one is worked out behind it.
 */
class GardenSummary
{
    private const FIRST = '2017-01-01';

    /**
     * A corrected low this cold is a night with frost risk. The model misses some of the last cold mornings of spring: 34 agreed
     * with the freeze dates of nine stations better than 32 did (scripts/weather/freeze_cutoff.py).
     */
    private const FROST = 34.0;

    private const HARD_FREEZE = 28.0;

    /** Fruit trees count the hours below this. */
    private const CHILL = 45.0;

    /** Days either side of a date that stand for it. Water use and rain change slowly, and rain is rare. */
    private const NEAR = ['heat' => 7, 'soil' => 7, 'use' => 15, 'rain' => 15];

    /** @return array<string, mixed>|null null when there is not one complete year */
    public function read(int $cityId): ?array
    {
        return Cache::flexible("weather.garden:1:$cityId", [6 * 3600, 48 * 3600], fn () => ['answer' => $this->work($cityId)])['answer'];
    }

    public static function has(int $cityId): bool
    {
        return isset(self::soils()[$cityId]);
    }

    /** @return array<int, array<string, mixed>> */
    private static function soils(): array
    {
        return json_decode((string) file_get_contents(resource_path('data/weather/soil-towns.json')), true, flags: JSON_THROW_ON_ERROR)['towns'];
    }

    private function work(int $cityId): ?array
    {
        $days = DB::connection('weather')->table('weather_daily')->where('city_id', $cityId)->where('date', '>=', self::FIRST);
        $last = (string) $days->clone()->whereNotNull('temp_max_f')->max('date');
        if ($last < '2018') {
            return null;
        }
        $lastYear = (int) substr($last, 0, 4);
        $correction = TemperatureCorrection::load();
        $nights = array_fill(2017, $lastYear - 2017, []);
        $chill = array_fill(2017, $lastYear - 2017, 0.0);
        $on = array_fill_keys(array_keys(self::NEAR), array_fill(0, 366, [0.0, 0]));

        // `et0_mm` holds inches: Open-Meteo is asked for inches and the column kept its first name.
        $rows = $days->where('date', '<', "$lastYear-01-01")->orderBy('date')
            ->select(['city_id', 'date', 'temp_max_f', 'temp_min_f', 'precipitation_in', 'soil_temp_0_7cm_f', 'et0_mm'])->cursor();
        foreach ($rows as $row) {
            $correction->row($row);
            $date = (string) $row->date;
            $slot = ValleySummary::slot($date);
            [$hi, $lo] = array_map(fn ($v) => $v === null ? null : (float) $v, [$row->temp_max_f, $row->temp_min_f]);
            if ($lo !== null && $lo <= self::FROST) {
                $nights[(int) substr($date, 0, 4)][] = [$slot, $lo <= self::HARD_FREEZE ? 1 : 0];
            }
            $month = (int) substr($date, 5, 2);
            if ($hi !== null && $lo !== null && ($month >= 11 || $month <= 2)) {
                $winter = (int) substr($date, 0, 4) - ($month <= 2 ? 1 : 0);
                $chill[$winter] = ($chill[$winter] ?? 0) + self::chillHours($hi, $lo);
            }
            foreach (['heat' => $hi, 'soil' => $row->soil_temp_0_7cm_f, 'use' => $row->et0_mm, 'rain' => $row->precipitation_in] as $what => $v) {
                if ($v !== null) {
                    $on[$what][$slot][0] += (float) $v;
                    $on[$what][$slot][1]++;
                }
            }
        }
        $usual = [];
        foreach (self::NEAR as $what => $near) {
            $usual[$what] = self::byDate($on[$what], $near, $what === 'heat' || $what === 'soil' ? 1 : 4);
            if ($usual[$what] === null) {
                return null;
            }
        }
        $soils = self::soils();

        return [
            'span' => $lastYear > 2018 ? '2017 to '.($lastYear - 1) : '2017',
            'last' => substr($last, 0, 10),
            'years' => array_map(fn (int $y, array $n) => ['y' => $y, 'nights' => $n], array_keys($nights), $nights),
            // Winters from one November to the next February; the first and the last have only one of their two ends.
            'winters' => array_map(fn (int $y) => (int) round($chill[$y]), $lastYear > 2018 ? range(2017, $lastYear - 2) : []),
            ...$usual,
            'ground' => $soils[$cityId],
            // The same four figures for each of the towns, for the marks beside this one's.
            'grounds' => array_map(fn (array $s) => ['ph' => $s['ph'], 'holds' => $s['holds'], 'om' => $s['om'], 'stop' => $s['stop']], array_values($soils)),
        ];
    }

    /** Hours below 45° in a day that runs smoothly between its low and its high. */
    public static function chillHours(float $high, float $low): float
    {
        if ($low >= self::CHILL) {
            return 0;
        }
        if ($high <= self::CHILL) {
            return 24;
        }

        return 24 * (0.5 + asin((self::CHILL - ($high + $low) / 2) / (($high - $low) / 2)) / M_PI);
    }

    /**
     * The average for each date over the days near it, in every year.
     *
     * @param  array<int, array{0: float, 1: int}>  $on  the sum and count of the values on each date
     * @return list<float>|null null when a date has no value near it
     */
    private static function byDate(array $on, int $near, int $places): ?array
    {
        $out = [];
        for ($s = 0; $s < 366; $s++) {
            [$sum, $n] = [0.0, 0];
            for ($k = -$near; $k <= $near; $k++) {
                [$v, $c] = $on[($s + $k + 366) % 366];
                $sum += $v;
                $n += $c;
            }
            if ($n === 0) {
                return null;
            }
            $out[] = round($sum / $n, $places);
        }

        return $out;
    }
}
