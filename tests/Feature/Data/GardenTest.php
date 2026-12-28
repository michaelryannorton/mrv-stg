<?php

namespace Tests\Feature\Data;

use App\Support\Weather\GardenSummary;
use App\Support\Weather\TemperatureCorrection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\WeatherDatabase;
use Tests\TestCase;

/** One community's garden year, for Garden & Grow (App\Support\Weather\GardenSummary). */
class GardenTest extends TestCase
{
    use WeatherDatabase;

    private const VICTORVILLE = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->useWeatherDatabase();
    }

    /** Mild days from 2017 to a day in 2020, with the days that stand out. */
    private function days(string $to = '2020-02-10', array $special = []): void
    {
        $rows = [];
        for ($d = Carbon::parse('2017-01-01'); $d->toDateString() <= $to; $d->addDay()) {
            $date = $d->toDateString();
            $rows[] = ['city_id' => self::VICTORVILLE, 'date' => $date, 'temp_max_f' => '80.0', 'temp_min_f' => '60.0', 'precipitation_in' => '0.010', 'soil_temp_0_7cm_f' => '65.0', 'et0_mm' => '0.200', ...($special[$date] ?? [])];
        }
        foreach (array_chunk($rows, 100) as $some) {
            DB::connection('weather')->table('weather_daily')->insert($some);
        }
    }

    public function test_gives_the_frost_nights_of_the_years_that_are_over(): void
    {
        $this->days(special: ['2017-03-02' => ['temp_min_f' => '10.0'], '2018-11-20' => ['temp_min_f' => '10.0'], '2020-01-05' => ['temp_min_f' => '10.0']]);

        $answer = $this->getJson('/data/v1/garden/1')->assertOk()->assertJsonPath('span', '2017 to 2019')->assertJsonPath('last', '2020-02-10')
            ->assertJsonPath('ground.name', 'Victorville')->assertJsonCount(36, 'grounds')->json();
        $this->assertSame([2017, 2018, 2019], array_column($answer['years'], 'y'));
        $this->assertSame([[[61, 1]], [[324, 1]], []], array_column($answer['years'], 'nights'), 'the year under way is left out');
        $this->assertCount(2, $answer['winters']);
        foreach (['heat', 'soil', 'use', 'rain'] as $what) {
            $this->assertCount(366, $answer[$what]);
        }
        $this->assertEquals([65.0, 0.2, 0.01], [$answer['soil'][180], $answer['use'][180], $answer['rain'][180]]);
    }

    /** The line is drawn on the corrected low, not on the stored one. */
    public function test_counts_frost_on_the_corrected_lows(): void
    {
        $low = fn (float $stored) => round(TemperatureCorrection::load()->value(self::VICTORVILLE, 'low', '2018-01-15', $stored), 1);
        $stored = collect(range(200, 500))->map(fn (int $v) => $v / 10);
        $last = $stored->last(fn (float $v) => $low($v) <= 34);
        $first = $stored->first(fn (float $v) => $low($v) > 34);
        $this->assertNotEquals(34.0, $last);

        $this->days(special: ['2018-01-15' => ['temp_min_f' => (string) $last], '2019-01-15' => ['temp_min_f' => (string) $first]]);
        $this->assertSame([[], [[14, 0]], []], array_column($this->getJson('/data/v1/garden/1')->json('years'), 'nights'));
    }

    public function test_counts_the_hours_below_45(): void
    {
        $this->assertSame([0.0, 24.0, 12.0], array_map(fn (array $d) => round(GardenSummary::chillHours(...$d), 6), [[60.0, 45.0], [45.0, 20.0], [55.0, 35.0]]));
        $this->assertEqualsWithDelta(8, GardenSummary::chillHours(60, 40), 0.01, 'a quarter of the way up from the low');
    }

    public function test_a_day_without_values_is_left_out(): void
    {
        $this->days(special: ['2018-06-01' => ['temp_max_f' => null, 'temp_min_f' => null, 'precipitation_in' => null, 'soil_temp_0_7cm_f' => null, 'et0_mm' => null]]);
        $this->assertEquals(65.0, $this->getJson('/data/v1/garden/1')->assertOk()->json('soil')[152]);
    }

    public function test_works_it_out_once_and_keeps_it(): void
    {
        $this->days();
        $this->getJson('/data/v1/garden/1')->assertOk();
        DB::connection('weather')->table('weather_daily')->delete();
        $this->getJson('/data/v1/garden/1')->assertOk();
    }

    public function test_says_so_when_there_is_not_one_complete_year_and_when_the_place_is_not_a_town(): void
    {
        $this->days('2017-06-30');
        $this->getJson('/data/v1/garden/1')->assertStatus(503);
        $this->getJson('/data/v1/garden/99999')->assertNotFound();
    }

    public function test_the_soils_are_those_of_the_same_towns(): void
    {
        $names = fn (string $file) => array_map(fn ($t) => $t['name'], json_decode(file_get_contents(resource_path("data/weather/$file.json")), true)['towns']);
        $this->assertEquals($names('valley-towns'), $names('soil-towns'));
    }
}
