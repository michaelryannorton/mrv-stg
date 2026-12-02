<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Healthchecks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HealthchecksTest extends TestCase
{
    private const KEY = 'test-key-not-a-real-credential';

    private function configure(?string $key = self::KEY): void
    {
        config(['services.healthchecks.api_key' => $key, 'services.healthchecks.base_url' => 'https://hc.test/api/v3']);
    }

    private function list(): array
    {
        return ['checks' => [
            ['name' => 'dispatcher', 'slug' => 'dispatcher', 'tags' => 'mrv', 'grace' => 120, 'n_pings' => 9000, 'status' => 'up',
                'last_ping' => '2026-12-02T12:00:03+00:00', 'next_ping' => '2026-12-02T12:01:03+00:00', 'timeout' => 60, 'unique_key' => 'abc123'],
            ['name' => 'ingest:ics - production', 'slug' => 'ingest-ics-production', 'grace' => 2700, 'n_pings' => 400, 'status' => 'grace',
                'last_ping' => null, 'next_ping' => null, 'schedule' => '12,42 * * * *', 'tz' => 'UTC', 'unique_key' => 'def456'],
        ]];
    }

    public function test_nothing_is_requested_without_a_key(): void
    {
        Http::fake();
        $this->configure(null);
        $hc = new Healthchecks;

        $this->assertFalse($hc->configured());
        $this->assertNull($hc->checks());
        $this->assertSame('not configured', $hc->failure);
        Http::assertNothingSent();
    }

    public function test_checks_are_listed_with_the_key_in_the_header_only_and_normalized(): void
    {
        Http::fake(['hc.test/api/v3/checks/' => Http::response($this->list())]);
        $this->configure();

        $checks = (new Healthchecks)->checks();

        $this->assertCount(2, $checks);
        $this->assertSame(['dispatcher', 'abc123', 'up', '2026-12-02 12:00:03', '60 s', 120], [
            $checks[0]['name'], $checks[0]['id'], $checks[0]['status'], $checks[0]['last_ping'], $checks[0]['period'], $checks[0]['grace_seconds'],
        ]);
        $this->assertSame('cron 12,42 * * * *', $checks[1]['period']);
        $this->assertNull($checks[1]['last_ping']);
        Http::assertSent(function (Request $request) {
            return $request->method() === 'GET'
                && $request->hasHeader('X-Api-Key', self::KEY)
                && ! str_contains($request->url(), self::KEY)
                && $request->url() === 'https://hc.test/api/v3/checks/';
        });
    }

    public function test_flips_are_read_by_unique_key_since_a_time_and_down_times_are_found(): void
    {
        Http::fake(['hc.test/api/v3/checks/abc123/flips/*' => Http::response(['flips' => [
            ['timestamp' => '2026-11-23T22:05:01+00:00', 'up' => 1],
            ['timestamp' => '2026-11-23T22:04:00+00:00', 'up' => 0],
        ]])]);
        $this->configure();
        $since = CarbonImmutable::parse('2026-11-23 00:37:00', 'UTC');

        $flips = (new Healthchecks)->flips('abc123', $since);

        $this->assertSame([['at' => '2026-11-23 22:04:00', 'up' => false], ['at' => '2026-11-23 22:05:01', 'up' => true]], $flips, 'oldest first');
        $this->assertSame(['2026-11-23 22:04:00'], Healthchecks::downTimes($flips));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'start='.$since->getTimestamp()) && ! str_contains($r->url(), self::KEY));
    }

    public function test_a_bare_list_of_flips_and_an_empty_answer_are_both_read(): void
    {
        $this->configure();
        Http::fake(['hc.test/api/v3/checks/abc123/flips/*' => Http::sequence()
            ->push([['timestamp' => '2026-11-23T22:04:00+00:00', 'up' => 0]])
            ->push(['flips' => []])
            ->push(['something' => 'else'])]);
        $hc = new Healthchecks;
        $since = CarbonImmutable::parse('2026-11-23 00:37:00', 'UTC');

        $this->assertSame([['at' => '2026-11-23 22:04:00', 'up' => false]], $hc->flips('abc123', $since));
        $this->assertSame([], $hc->flips('abc123', $since), 'no flips is an empty list, not a failure');
        $this->assertNull($hc->flips('abc123', $since));
        $this->assertSame('unexpected answer', $hc->failure);
    }

    public function test_a_bad_id_is_refused_without_a_request(): void
    {
        Http::fake();
        $this->configure();
        $hc = new Healthchecks;

        $this->assertNull($hc->flips('../checks', CarbonImmutable::now()));
        $this->assertSame('bad check id', $hc->failure);
        Http::assertNothingSent();
    }

    public function test_failures_return_null_with_a_short_reason_and_never_throw(): void
    {
        $this->configure();
        Http::fake(['*' => Http::response(['error' => 'wrong api key '.self::KEY], 401)]);
        $hc = new Healthchecks;
        $this->assertNull($hc->checks());
        $this->assertSame('HTTP 401', $hc->failure, 'the status only, never the body');

        Http::fake(['*' => fn () => throw new ConnectionException('timed out')]);
        $hc = new Healthchecks;
        $this->assertNull($hc->checks());
        $this->assertSame('unreachable', $hc->failure);

        Http::fake(['*' => Http::response('not json', 200)]);
        $hc = new Healthchecks;
        $this->assertNull($hc->checks());
    }

    public function test_the_report_command_prints_checks_and_down_events_and_never_the_key(): void
    {
        Http::fake([
            'hc.test/api/v3/checks/' => Http::response($this->list()),
            'hc.test/api/v3/checks/abc123/flips/*' => Http::response(['flips' => [['timestamp' => '2026-11-23T22:04:00+00:00', 'up' => 0], ['timestamp' => '2026-11-23T22:05:00+00:00', 'up' => 1]]]),
            'hc.test/api/v3/checks/def456/flips/*' => Http::response(['flips' => []]),
        ]);
        $this->configure();

        $this->artisan('healthchecks:report', ['--since' => '2026-11-23 00:37'])
            ->expectsOutputToContain('down events since 2026-11-23 00:37:00 UTC')
            ->expectsOutputToContain('dispatcher: down at (UTC) 2026-11-23 22:04:00')
            ->doesntExpectOutputToContain(self::KEY)
            ->assertExitCode(0);
    }

    public function test_the_report_command_says_so_when_it_cannot_read_and_for_a_bad_time(): void
    {
        $this->configure(null);
        $this->artisan('healthchecks:report')->expectsOutputToContain('was not read: not configured')->assertExitCode(1);

        $this->configure();
        $this->artisan('healthchecks:report', ['--since' => 'no such time'])->expectsOutputToContain('not understood')->assertExitCode(2);
    }
}
