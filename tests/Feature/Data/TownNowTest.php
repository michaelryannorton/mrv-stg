<?php

namespace Tests\Feature\Data;

use App\Support\Weather\TownNow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The reading, alerts and forecast on Weather by Town (App\Support\Weather\TownNow). No request leaves the test. */
class TownNowTest extends TestCase
{
    private const VICTORVILLE = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-28 20:00:00');
    }

    private function forecast(int $high = 57): array
    {
        return ['properties' => ['periods' => [
            ['startTime' => '2026-12-28T06:00:00-08:00', 'isDaytime' => true, 'temperature' => $high, 'probabilityOfPrecipitation' => ['value' => null], 'shortForecast' => 'Sunny', 'detailedForecast' => 'Sunny, with gusts as high as 35 mph.'],
            ['startTime' => '2026-12-28T18:00:00-08:00', 'isDaytime' => false, 'temperature' => 31, 'probabilityOfPrecipitation' => ['value' => 40], 'shortForecast' => 'Rain', 'detailedForecast' => 'Rain likely.'],
        ]]];
    }

    private function observation(?float $celsius, string $at = '2026-12-28T19:40:00+00:00'): array
    {
        return ['features' => [['properties' => ['timestamp' => $at, 'temperature' => ['value' => $celsius]]]]];
    }

    private function alert(string $event): array
    {
        return ['properties' => ['event' => $event, 'headline' => "$event issued", 'ends' => null, 'expires' => '2026-12-29T00:00:00-08:00']];
    }

    public function test_gives_the_reading_alerts_and_forecast_of_a_town(): void
    {
        Http::fake([
            '*/forecast' => Http::response($this->forecast()),
            '*/alerts/*' => Http::response(['features' => [$this->alert('Wind Advisory'), $this->alert('Wind Advisory')]]),
            '*/observations*' => Http::response($this->observation(10)),
        ]);

        $this->getJson('/data/v1/now/1')->assertOk()
            ->assertJsonPath('reading.f', 50)
            ->assertJsonCount(1, 'alerts')
            ->assertJsonPath('forecast.0', ['start' => '2026-12-28T06:00:00-08:00', 'day' => true, 'f' => 57, 'rain' => 0, 'short' => 'Sunny', 'wind' => 0, 'gust' => 35])
            ->assertJsonPath('forecast.1.rain', 40);

        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', config('services.nws.user_agent')));
    }

    public function test_asks_again_only_when_an_answer_is_due(): void
    {
        Http::fake([
            '*/forecast' => Http::response($this->forecast()),
            '*/alerts/*' => Http::response(['features' => []]),
            '*/observations*' => Http::response($this->observation(10)),
        ]);
        $first = count((new TownNow)->for(self::VICTORVILLE)) ? Http::recorded()->count() : 0;
        (new TownNow)->for(self::VICTORVILLE);
        $this->assertSame($first, Http::recorded()->count());

        $this->travel(6)->minutes(); // alerts are due, the rest is not
        (new TownNow)->for(self::VICTORVILLE);
        $this->assertSame($first + 1, Http::recorded()->count());
    }

    public function test_keeps_the_last_answer_when_the_weather_service_fails_then_says_it_does_not_know(): void
    {
        $down = false;
        Http::fake(function ($request) use (&$down) {
            return $down ? Http::response('', 503) : Http::response(match (true) {
                str_contains($request->url(), 'alerts') => ['features' => []],
                str_contains($request->url(), 'observations') => $this->observation(10),
                default => $this->forecast(),
            });
        });
        $this->assertSame([], (new TownNow)->for(self::VICTORVILLE)['alerts']);

        $down = true;
        $this->travel(10)->minutes();
        $this->assertSame([], (new TownNow)->for(self::VICTORVILLE)['alerts']);
        $asked = Http::recorded()->count();
        (new TownNow)->for(self::VICTORVILLE);
        $this->assertSame($asked, Http::recorded()->count(), 'a failure is not asked about again at once');

        $this->travel(25)->minutes();
        $late = (new TownNow)->for(self::VICTORVILLE);
        $this->assertNull($late['alerts'], 'not known is not the same as none');
        $this->assertNotNull($late['forecast']);

        $this->travel(7)->hours();
        $this->assertNull((new TownNow)->for(self::VICTORVILLE)['forecast']);
    }

    public function test_takes_the_newest_report_that_has_a_temperature(): void
    {
        Http::fake([
            '*/observations*' => Http::response(['features' => [
                ...$this->observation(null, '2026-12-28T19:55:00+00:00')['features'],
                ...$this->observation(10, '2026-12-28T19:35:00+00:00')['features'],
                ...$this->observation(20, '2026-12-28T19:15:00+00:00')['features'],
            ]]),
            '*' => Http::response([], 503),
        ]);

        $this->assertSame('2026-12-28T19:35:00+00:00', app(TownNow::class)->for(self::VICTORVILLE)['reading']['at']);
    }

    public function test_passes_over_a_station_that_is_silent_or_has_no_temperature(): void
    {
        $stations = json_decode(file_get_contents(resource_path('data/weather/nws-towns.json')), true)['towns'][self::VICTORVILLE]['stations'];
        Http::fake([
            "*/stations/{$stations[0]['id']}/*" => Http::response($this->observation(null)),
            "*/stations/{$stations[1]['id']}/*" => Http::response($this->observation(5, '2026-12-28T12:00:00+00:00')),
            "*/stations/{$stations[2]['id']}/*" => Http::response($this->observation(20)),
            '*' => Http::response([], 500),
        ]);

        $now = (new TownNow)->for(self::VICTORVILLE);
        $this->assertSame(68.0, $now['reading']['f']);
        $this->assertSame($stations[2]['name'], $now['reading']['station']);
        $this->assertNull($now['alerts']);
        $this->assertNull($now['forecast']);
    }

    public function test_an_answer_in_an_unknown_shape_is_a_failed_one(): void
    {
        Http::fake(['*' => Http::response(['properties' => ['periods' => [['odd' => 1]]], 'features' => 'odd'])]);

        $now = (new TownNow)->for(self::VICTORVILLE);
        $this->assertNull($now['forecast']);
        $this->assertNull($now['alerts']);
        $this->assertNull($now['reading']);
    }

    public function test_a_place_that_is_not_one_of_the_towns_is_not_found(): void
    {
        $this->getJson('/data/v1/now/99999')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_the_towns_are_those_the_temperature_correction_knows(): void
    {
        $names = fn (string $file) => collect(json_decode(file_get_contents(resource_path("data/weather/$file")), true)['towns'])->map(fn ($t) => $t['name'])->all();
        $this->assertEquals($names('temperature-correction.json'), $names('nws-towns.json'));
    }

    public function test_the_old_address_leads_to_the_new_one_with_its_town(): void
    {
        $this->get('/city-explorer?city=Big+Bear+City&range=2026&metric=max')->assertStatus(301)->assertRedirect('/weather-by-town?city=Big%20Bear%20City');
    }
}
