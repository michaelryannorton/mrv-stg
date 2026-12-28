<?php

namespace App\Support\Weather;

/**
 * The stored daily highs and lows are a weather model's, and here the model runs too cool by day and too warm at night. This
 * corrects them as they are read; the stored values stay as they came. For each community and month the correction pairs the
 * model's values with those of a nearby station, or of Daymet where no station is near, at the same rank (the 5th percentile
 * with the 5th, and so on), and slides from month to month. Beyond the 5th and 95th percentiles the shift stays the same.
 *
 * The figures are fitted to 2017 to 2025 by scripts/weather/temperature_correction.py in the project folder and written here by
 * export_correction.py. Days before 2017 come from another model and are left alone, as are points that are not one of the 36
 * communities. "Feels like" moves by as many degrees as the temperature it belongs to.
 */
final class TemperatureCorrection
{
    /** What each corrected temperature column carries with it. */
    public const COLUMNS = ['temp_max_f' => ['high', 'feels_max_f'], 'temp_min_f' => ['low', 'feels_min_f']];

    /** @param  array<int|string, array{high: list<array{0: list<float>, 1: list<float>}>, low: list<array{0: list<float>, 1: list<float>}>}>  $towns */
    private function __construct(private readonly array $towns, private readonly string $from) {}

    public static function load(): self
    {
        $data = json_decode((string) file_get_contents(resource_path('data/weather/temperature-correction.json')), true, 512, JSON_THROW_ON_ERROR);

        return new self($data['towns'], $data['from']);
    }

    /** A high or low as corrected, unrounded; as given when there is no correction for the place or the day. */
    public function value(int $city, string $which, string $date, float $value): float
    {
        $months = $this->towns[$city][$which] ?? null;
        if ($months === null || $date < $this->from) {
            return $value;
        }
        $month = (int) substr($date, 5, 2) - 1;
        $offset = ((int) substr($date, 8, 2) - 15) / 30.4;
        $near = ($month + ($offset >= 0 ? 1 : 11)) % 12;
        $weight = abs($offset);

        return self::atRank($months[$month], $value) * (1 - $weight) + self::atRank($months[$near], $value) * $weight;
    }

    /**
     * A weather_daily row with its temperatures corrected, each value in the type and with the one decimal it came with. On a day
     * when the high and low are almost equal the two corrections can cross; the low then stops at the high.
     */
    public function row(object $row): object
    {
        if (! isset($this->towns[(int) $row->city_id]) || (string) $row->date < $this->from) {
            return $row;
        }
        $ceiling = INF;
        foreach (self::COLUMNS as $column => [$which, $feels]) {
            if (! isset($row->{$column})) {
                continue;
            }
            $before = (float) $row->{$column};
            $after = min($ceiling, round($this->value((int) $row->city_id, $which, (string) $row->date, $before), 1));
            $ceiling = $after;
            $row->{$column} = self::like($row->{$column}, $after);
            if (isset($row->{$feels})) {
                $row->{$feels} = self::like($row->{$feels}, round((float) $row->{$feels} + $after - $before, 1));
            }
        }

        return $row;
    }

    private static function like(mixed $was, float $value): string|float
    {
        return is_string($was) ? number_format($value, 1, '.', '') : $value;
    }

    /** @param  array{0: list<float>, 1: list<float>}  $pairs  the model's values and the true ones, both rising */
    private static function atRank(array $pairs, float $value): float
    {
        [$model, $true] = $pairs;
        $last = count($model) - 1;
        if ($value <= $model[0]) {
            return $value + $true[0] - $model[0];
        }
        if ($value >= $model[$last]) {
            return $value + $true[$last] - $model[$last];
        }
        $i = 0;
        while ($value > $model[$i + 1]) {
            $i++;
        }
        $span = $model[$i + 1] - $model[$i];

        return $true[$i] + ($span > 0 ? ($true[$i + 1] - $true[$i]) * ($value - $model[$i]) / $span : 0);
    }
}
