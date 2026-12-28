<?php

namespace App\Support\Weather;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the National Weather Service says now for one of the 36 communities: the newest reading near it, active alerts and the
 * seven-day forecast, for the Weather by Town page.
 *
 * Nothing is asked for until a visitor opens a town, and the answers are shared by everyone who opens it after: the number of
 * requests follows the clock, not the visitors. The addresses come only from resources/data/weather/nws-towns.json (written by
 * scripts/weather/export_nws_towns.py in the project's root), never from a visitor. A part that cannot be read keeps its last
 * answer for as long as that answer is still of use, then is null; for alerts, null means "not known", which is not "none".
 */
class TownNow
{
    /** For each part: seconds before it is asked for again, and seconds after which an old answer is no longer shown. */
    private const TIMES = ['forecast' => [3600, 6 * 3600], 'alerts' => [300, 1800], 'station' => [600, 3 * 3600]];

    private const RETRY_AFTER = 120;

    /** A reading older than this is not the weather now. */
    private const READING_HOURS = 3;

    private const API = 'https://api.weather.gov';

    /** @var array<int, array{name: string, lat: float, lon: float, grid: string, stations: list<array{id: string, name: string, miles: float}>}> */
    private array $towns;

    public function __construct()
    {
        $this->towns = json_decode((string) file_get_contents(resource_path('data/weather/nws-towns.json')), true, flags: JSON_THROW_ON_ERROR)['towns'];
    }

    public function has(int $cityId): bool
    {
        return isset($this->towns[$cityId]);
    }

    /** @return array{reading: ?array<string, mixed>, alerts: ?list<array<string, mixed>>, forecast: ?list<array<string, mixed>>, page: string} */
    public function for(int $cityId): array
    {
        $town = $this->towns[$cityId];
        $point = "{$town['lat']},{$town['lon']}";
        $parts = [
            'forecast' => ['forecast', "/gridpoints/{$town['grid']}/forecast"],
            'alerts' => ['alerts', "/alerts/active?point=$point"],
        ];
        foreach ($town['stations'] as $station) {
            $parts[$station['id']] = ['station', "/stations/{$station['id']}/observations?limit=12"];
        }
        $values = $this->read($parts);

        $reading = null;
        foreach ($town['stations'] as $station) {
            $seen = $values[$station['id']];
            if ($seen && Carbon::parse($seen['at'])->gt(now()->subHours(self::READING_HOURS))) {
                $reading = [...$seen, 'station' => $station['name'], 'miles' => $station['miles']];
                break;
            }
        }

        return [
            'reading' => $reading,
            'alerts' => $values['alerts'],
            'forecast' => $values['forecast'],
            'page' => "https://forecast.weather.gov/MapClick.php?lat={$town['lat']}&lon={$town['lon']}",
        ];
    }

    /**
     * Each part from the cache, asking the Weather Service at the same time for those that are due.
     *
     * @param  array<string, array{0: string, 1: string}>  $parts
     * @return array<string, mixed>
     */
    private function read(array $parts): array
    {
        $now = now()->getTimestamp();
        $kept = [];
        $due = [];
        foreach ($parts as $name => [$kind, $path]) {
            $kept[$name] = Cache::get($this->key($path)) ?? ['value' => null, 'at' => 0, 'tried' => 0];
            $wait = $kept[$name]['at'] === $kept[$name]['tried'] ? self::TIMES[$kind][0] : self::RETRY_AFTER;
            // The one who marks a part as being asked for asks for it; anyone else meanwhile gets the answer that is kept.
            if ($now - $kept[$name]['tried'] >= $wait && Cache::add($this->key($path).':asking', 1, 15)) {
                $due[$name] = $path;
            }
        }

        foreach ($due ? $this->ask($due) : [] as $name => $answer) {
            [$kind, $path] = $parts[$name];
            $value = null;
            try {
                if ($answer instanceof Response && $answer->successful()) {
                    $value = match ($kind) {
                        'forecast' => $this->forecast($answer->json('properties.periods')),
                        'alerts' => $this->alerts($answer->json('features')),
                        default => $this->station($answer->json('features')),
                    };
                }
            } catch (Throwable $e) {
                report($e); // an answer in a shape not seen before is a failed one
            }
            if ($value === null && $kind !== 'station') {
                Log::info('Weather Service: no answer to use', ['path' => $path, 'why' => $answer instanceof Response ? $answer->status() : $answer->getMessage()]);
            }
            $kept[$name] = $value === null ? [...$kept[$name], 'tried' => $now] : ['value' => $value, 'at' => $now, 'tried' => $now];
            Cache::put($this->key($path), $kept[$name], self::TIMES[$kind][1]);
            Cache::forget($this->key($path).':asking');
        }

        return collect($parts)->map(fn (array $part, string $name) => $now - $kept[$name]['at'] < self::TIMES[$part[0]][1] ? $kept[$name]['value'] : null)->all();
    }

    /**
     * @param  array<string, string>  $paths
     * @return array<string, Response|ConnectionException|Throwable>
     */
    private function ask(array $paths): array
    {
        return Http::pool(fn (Pool $pool) => collect($paths)->map(fn (string $path, string $name) => $pool->as($name)
            ->withUserAgent(config('services.nws.user_agent'))->accept('application/geo+json')->connectTimeout(3)->timeout(6)
            ->get(self::API.$path))->all());
    }

    private function key(string $path): string
    {
        return 'weather.now:'.md5($path);
    }

    /** @return list<array<string, mixed>>|null */
    private function forecast(mixed $periods): ?array
    {
        if (! is_array($periods) || $periods === []) {
            return null;
        }

        return array_map(fn (array $p) => [
            'start' => (string) $p['startTime'],
            'day' => (bool) $p['isDaytime'],
            'f' => (int) $p['temperature'],
            'rain' => (int) ($p['probabilityOfPrecipitation']['value'] ?? 0),
            'short' => (string) $p['shortForecast'],
            // The strongest gust is given only in the sentence.
            'gust' => preg_match('/gusts as high as (\d+)/', $p['detailedForecast'] ?? '', $m) ? (int) $m[1] : 0,
        ], array_values($periods));
    }

    /** @return list<array<string, mixed>>|null */
    private function alerts(mixed $features): ?array
    {
        if (! is_array($features)) {
            return null;
        }

        // The same event can be issued for two zones that meet at a town: it is shown once.
        return collect($features)->map(fn (array $f) => [
            'event' => (string) $f['properties']['event'],
            'headline' => (string) ($f['properties']['headline'] ?? ''),
            'ends' => $f['properties']['ends'] ?? $f['properties']['expires'] ?? null,
        ])->unique('event')->values()->all();
    }

    /**
     * The newest report that has a temperature: many stations send some reports without one.
     *
     * @return array{f: float, at: string}|null
     */
    private function station(mixed $features): ?array
    {
        foreach (is_array($features) ? $features : [] as $feature) {
            $report = $feature['properties'] ?? [];
            $celsius = $report['temperature']['value'] ?? null;
            if (is_numeric($celsius) && isset($report['timestamp'])) {
                return ['f' => round($celsius * 1.8 + 32, 1), 'at' => (string) $report['timestamp']];
            }
        }

        return null;
    }
}
