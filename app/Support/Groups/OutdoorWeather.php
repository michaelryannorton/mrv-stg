<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Support\Weather\TemperatureCorrection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * For an outdoor event, what the weather database holds about the town its leader picked: the usual high and low for the
 * date and, from the day before, the latest reading and the day's air quality. No forecast is made. The weather database
 * being away leaves the event page without the box, never without the page.
 */
class OutdoorWeather
{
    /** A reading older than this says nothing about now. */
    private const FRESH_HOURS = 3;

    /** @return array<int, string> the towns a leader can pick */
    public static function towns(): array
    {
        try {
            return Cache::remember('groups.weather.towns', now()->addHour(),
                fn () => DB::connection('weather')->table('cities')->orderBy('name')->pluck('name', 'id')->all());
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<string, mixed>|null */
    public static function forEvent(Event $event): ?array
    {
        $city = $event->settings?->weather_city_id;
        if (! $event->settings?->outdoors || $city === null || $event->status !== 'scheduled' || $event->lastMoment()->isPast()) {
            return null;
        }
        $town = self::towns()[$city] ?? null;
        if ($town === null) {
            return null;
        }
        try {
            $date = CarbonImmutable::instance($event->start_at)->setTimezone(GroupEvents::ZONE);
            $soon = now()->greaterThanOrEqualTo($event->start_at->copy()->subDay());
            $typical = self::typical($city, $date);
            $now = $soon ? self::reading($city) : null;
            $air = $soon ? self::air($city) : null;

            return $typical === null && $now === null && $air === null ? null
                : ['town' => $town, 'date' => $date->isoFormat('MMMM D'), 'typical' => $typical, 'now' => $now, 'air' => $air];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** The average high and low on this day of the year since 2017, corrected as on the weather pages. */
    private static function typical(int $city, CarbonImmutable $date): ?array
    {
        return Cache::remember("groups.weather.usual.{$city}.{$date->format('md')}", now()->addDay(), function () use ($city, $date) {
            $rows = DB::connection('weather')->table('weather_daily')->where('city_id', $city)
                ->where('date', '>=', '2017-01-01')->whereMonth('date', $date->month)->whereDay('date', $date->day)
                ->whereNotNull('temp_max_f')->whereNotNull('temp_min_f')->get(['city_id', 'date', 'temp_max_f', 'temp_min_f']);
            $correction = TemperatureCorrection::load();
            $rows->each(fn (object $row) => $correction->row($row));

            return $rows->isEmpty() ? null : [
                'high' => (int) round($rows->avg('temp_max_f')),
                'low' => (int) round($rows->avg('temp_min_f')),
                'from' => (int) substr((string) $rows->min('date'), 0, 4),
                'to' => (int) substr((string) $rows->max('date'), 0, 4),
            ];
        });
    }

    /** The latest observation, whose time the weather database keeps as Pacific. */
    private static function reading(int $city): ?array
    {
        $since = now(GroupEvents::ZONE)->subHours(self::FRESH_HOURS)->format('Y-m-d H:i:s');
        $row = DB::connection('weather')->table('live_conditions_log')->where('city_id', $city)
            ->where('observed_at', '>=', $since)->orderByDesc('observed_at')->first();

        return $row === null || $row->temp_f === null ? null : [
            'at' => CarbonImmutable::parse($row->observed_at, GroupEvents::ZONE)->isoFormat('LT'),
            'temp' => (int) round($row->temp_f),
            'condition' => $row->condition_text ?: null,
            'wind' => $row->wind_speed_mph === null ? null : (int) round($row->wind_speed_mph),
            'alerts' => $row->active_alerts ?: null,
        ];
    }

    private static function air(int $city): ?array
    {
        $today = now(GroupEvents::ZONE);
        $row = DB::connection('weather')->table('air_quality_daily')->where('city_id', $city)
            ->whereBetween('date', [$today->copy()->subDay()->toDateString(), $today->toDateString()])
            ->whereNotNull('aqi_us')->orderByDesc('date')->first();

        return $row === null ? null : [
            'aqi' => (int) round($row->aqi_us),
            'date' => CarbonImmutable::parse(substr((string) $row->date, 0, 10))->isoFormat('MMMM D'),
        ];
    }
}
