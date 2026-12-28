<?php

namespace Tests\Feature\Data;

use App\Support\Weather\TemperatureCorrection;
use App\Support\Weather\TownNow;
use App\Support\Weather\ValleySummary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\WeatherDatabase;
use Tests\TestCase;

/** The 36 communities together, for the Overview (App\Support\Weather\ValleySummary and TownNow::everyTown). No request leaves the test. */
class ValleyTest extends TestCase
{
    use WeatherDatabase;

    private const VICTORVILLE = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-28 20:00:00');
        $this->useWeatherDatabase();
    }

    /** Victorville from 2017 to a day in 2019: 90 and 50 as stored, with a few days that stand out. */
    private function days(string $to = '2019-02-10', array $special = []): void
    {
        DB::connection('weather')->table('cities')->insert(['id' => self::VICTORVILLE, 'name' => 'Victorville', 'place_type' => 'city', 'latitude' => '34.5361', 'longitude' => '-117.2911']);
        $rows = [];
        for ($d = Carbon::parse('2017-01-01'); $d->toDateString() <= $to; $d->addDay()) {
            $date = $d->toDateString();
            $rows[] = ['city_id' => self::VICTORVILLE, 'date' => $date, 'temp_max_f' => '90.0', 'temp_min_f' => '50.0', 'precipitation_in' => '0.010', 'wind_gust_max_mph' => '20.0', 'cloud_cover_avg_pct' => '10.0', ...($special[$date] ?? [])];
        }
        foreach (array_chunk($rows, 100) as $some) {
            DB::connection('weather')->table('weather_daily')->insert($some);
        }
    }

    public function test_gives_what_is_usual_from_the_years_that_are_over(): void
    {
        $this->days(special: [
            '2017-07-04' => ['wind_gust_max_mph' => '45.0'], '2018-07-04' => ['wind_gust_max_mph' => '61.0', 'precipitation_in' => '1.500'],
            '2019-02-01' => ['wind_gust_max_mph' => '70.0', 'temp_min_f' => '9.0'], // a record, though its year is not over
        ]);
        $answer = $this->getJson('/data/v1/valley')->assertOk()
            ->assertJsonPath('span', '2017 to 2018')->assertJsonPath('last', '2019-02-10')->assertJsonCount(1, 'towns')
            ->assertJsonPath('records.gust', ['v' => 70, 'date' => '2019-02-01', 'towns' => ['Victorville']])
            ->assertJsonPath('records.wet.date', '2018-07-04')->assertJsonPath('records.cold.date', '2019-02-01')->json();
        $town = $answer['towns'][0];
        $this->assertSame(['Victorville', 2743, 'desert'], [$town['name'], $town['ft'], $town['group']]);
        $this->assertEquals(1, $town['windy']);
        $this->assertEqualsWithDelta(31 * 0.01 + (1.5 - 0.01) / 2, $town['rain'][6], 0.01);
        $this->assertEquals(1.0, $town['gust'][6]);

        // The highs are the corrected ones.
        $july = array_map(fn (int $d) => round(TemperatureCorrection::load()->value(self::VICTORVILLE, 'high', sprintf('2018-07-%02d', $d), 90.0), 1), range(1, 31));
        sort($july);
        $this->assertEquals($july[15], $town['hi'][6]);

        // January 2019 is a whole month; February 2019 is under way and left out.
        $this->assertArrayHasKey('2019-01', $answer['months']);
        $this->assertArrayNotHasKey('2019-02', $answer['months']);
        $this->assertEqualsWithDelta(0, $answer['months']['2018-07'], 0.3);
    }

    /** Some days have no cloud cover: clear days are counted among those that do, month by month. */
    public function test_counts_clear_days_as_a_share_of_the_days_with_cloud_cover(): void
    {
        $this->days('2018-01-05');
        $dry = DB::connection('weather')->table('weather_daily')->where('precipitation_in', '0.010');
        $dry->clone()->whereBetween('date', ['2017-06-01', '2017-06-30'])->update(['precipitation_in' => '0.000']);
        $dry->clone()->where('date', '2017-07-01')->update(['precipitation_in' => '0.000']);
        // June: ten days unknown, ten clear, ten cloudy. July: one clear day and 30 with rain.
        DB::connection('weather')->table('weather_daily')->whereBetween('date', ['2017-06-01', '2017-06-10'])->update(['cloud_cover_avg_pct' => null]);
        DB::connection('weather')->table('weather_daily')->whereBetween('date', ['2017-06-11', '2017-06-20'])->update(['cloud_cover_avg_pct' => '30.0']);
        $this->getJson('/data/v1/valley')->assertOk()->assertJsonPath('towns.0.clear', 16);

        DB::connection('weather')->table('weather_daily')->update(['cloud_cover_avg_pct' => null]);
        Cache::flush();
        $this->getJson('/data/v1/valley')->assertOk()->assertJsonPath('towns.0.clear', null);
    }

    public function test_works_it_out_once_and_keeps_it(): void
    {
        $this->days();
        $this->getJson('/data/v1/valley')->assertOk();
        DB::connection('weather')->table('weather_daily')->delete();
        $this->getJson('/data/v1/valley')->assertOk()->assertJsonCount(1, 'towns');
    }

    public function test_says_so_when_there_is_not_one_complete_year(): void
    {
        $this->days('2017-06-30');
        $this->getJson('/data/v1/valley')->assertStatus(503);
    }

    public function test_a_date_has_the_same_place_in_every_year(): void
    {
        $this->assertSame([0, 58, 59, 60, 365], array_map(ValleySummary::slot(...), ['2019-01-01', '2019-02-28', '2020-02-29', '2019-03-01', '2019-12-31']));
    }

    private function forecast(): array
    {
        return ['properties' => ['periods' => [
            ['startTime' => '2026-12-28T06:00:00-08:00', 'isDaytime' => true, 'temperature' => 57, 'windSpeed' => '10 to 15 mph', 'shortForecast' => 'Sunny', 'detailedForecast' => 'Sunny.'],
        ]]];
    }

    private function alert(string $event, array $zones, ?array $ring = null): array
    {
        return ['geometry' => $ring ? ['type' => 'Polygon', 'coordinates' => [$ring]] : null, 'properties' => ['event' => $event, 'affectedZones' => array_map(fn ($z) => "https://api.weather.gov/zones/forecast/$z", $zones)]];
    }

    public function test_the_week_has_each_towns_forecast_and_the_usual_for_its_dates(): void
    {
        $this->days();
        Http::fake(['*/forecast' => Http::response($this->forecast()), '*/alerts/*' => Http::response(['features' => []])]);

        $week = $this->getJson('/data/v1/valley/week')->assertOk()->assertJsonPath('from', '2026-12-28')->assertJsonCount(36, 'towns')->assertJsonPath('alerts', [])->json();
        $this->assertSame(15, $week['towns'][self::VICTORVILLE]['forecast'][0]['wind']);
        $this->assertCount(9, $week['towns'][self::VICTORVILLE]['usual']);
        $this->assertSame((int) round(TemperatureCorrection::load()->value(self::VICTORVILLE, 'high', '2018-12-28', 90.0)), $week['towns'][self::VICTORVILLE]['usual'][0][0]);
        $this->assertSame(37, Http::recorded()->count(), 'one request a town, and one for the alerts of all of them');

        // Weather by Town uses the same answers: only the parts it alone needs are asked for.
        app(TownNow::class)->for(self::VICTORVILLE);
        $this->assertCount(37, Http::recorded(fn ($request) => str_ends_with($request->url(), '/forecast') || str_contains($request->url(), 'zone=')));
        $asked = Http::recorded()->count();
        $this->getJson('/data/v1/valley/week')->assertOk();
        $this->assertSame($asked, Http::recorded()->count());
    }

    public function test_an_alert_covers_the_towns_in_its_zones_or_inside_its_shape(): void
    {
        $towns = json_decode(file_get_contents(resource_path('data/weather/valley-towns.json')), true)['towns'];
        $zone = $towns[self::VICTORVILLE]['zones'][1];
        $in = array_keys(array_filter($towns, fn ($t) => in_array($zone, $t['zones'], true)));
        $this->assertGreaterThan(1, count($in));
        $box = [[-117.35, 34.50], [-117.25, 34.50], [-117.25, 34.58], [-117.35, 34.58], [-117.35, 34.50]]; // around Victorville
        Http::fake(['*/forecast' => Http::response($this->forecast()), '*/alerts/*' => Http::response(['features' => [
            $this->alert('Wind Advisory', [$zone, 'CAZ999']),
            $this->alert('Flash Flood Warning', ['CAC071'], $box),
            $this->alert('Flood Watch', ['CAZ999']),
        ]])]);

        $alerts = app(TownNow::class)->everyTown()['alerts'];
        $this->assertSame(['Wind Advisory', 'Flash Flood Warning'], array_column($alerts, 'event'));
        $this->assertEqualsCanonicalizing($in, $alerts[0]['towns']);
        $this->assertSame([self::VICTORVILLE], $alerts[1]['towns']);
    }

    public function test_the_week_answers_when_the_weather_service_does_not(): void
    {
        $this->days();
        Http::fake(['*' => Http::response('', 503)]);
        $this->getJson('/data/v1/valley/week')->assertOk()->assertJsonPath('alerts', null)->assertJsonPath('towns.1.forecast', null);
    }

    public function test_the_towns_are_the_same_in_both_files(): void
    {
        $names = fn (string $file) => array_map(fn ($t) => $t['name'], json_decode(file_get_contents(resource_path("data/weather/$file.json")), true)['towns']);
        $this->assertEquals($names('nws-towns'), $names('valley-towns'));
    }
}
