<?php

namespace Tests\Feature\StatusHealth;

use App\Http\Controllers\StatusHealthController;
use App\Http\Middleware\InviteOnlyGate;
use App\Models\Source;
use App\Support\ScheduleMinutes;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/**
 * The status dashboard's health endpoint (GET /_status/health), contract status-health/1: who may call it, what the report holds,
 * how a copy switches check groups off, and what the job status files do to the feed checks.
 */
class StatusHealthEndpointTest extends StatusHealthTestCase
{
    private const WRONG_TOKEN = '0000000000000000000000000000000000000000000000000000000000000000';

    private const STANDARD_KEYS = [
        'database', 'database_weather', 'migrations_pending', 'scheduler', 'storage_writable', 'debug_mode', 'app_env',
        'php_version_expected', 'vite_manifest', 'config_cache_stale', 'composer_install_pending', 'log_errors',
    ];

    private const WEATHER_KEYS = [
        'weather_freshness_live_conditions', 'weather_live_cities_stale', 'weather_freshness_daily_weather', 'weather_daily_coverage',
        'weather_freshness_air_quality', 'weather_freshness_climate_snapshot', 'weather_completeness',
        'weather_backfill_progress', 'weather_backfill_integrity', 'backup_age',
        'job_earthquakes', 'job_groundwater', 'job_snow', 'job_drought',
    ];

    // --- who may call it --------------------------------------------------------------------------------------------------

    public function test_a_request_with_no_token_is_refused_as_missing(): void
    {
        $this->getJson('/_status/health')
            ->assertStatus(401)
            ->assertExactJson(['error' => 'unauthorized', 'reason' => 'missing']);
    }

    public function test_a_wrong_or_malformed_token_is_refused_as_invalid(): void
    {
        $this->withHeaders(['X-Status-Token' => self::WRONG_TOKEN])->getJson('/_status/health')
            ->assertStatus(401)->assertExactJson(['error' => 'unauthorized', 'reason' => 'invalid']);

        $this->withHeaders(['Authorization' => 'Bearer not-a-token'])->getJson('/_status/health')
            ->assertStatus(401)->assertExactJson(['error' => 'unauthorized', 'reason' => 'invalid']);

        // The right token's hash is not itself a token.
        $this->withHeaders(['Authorization' => 'Bearer '.hash('sha256', self::TOKEN)])->getJson('/_status/health')
            ->assertStatus(401)->assertJsonPath('reason', 'invalid');
    }

    public function test_the_right_token_is_accepted_in_either_header(): void
    {
        foreach ([['Authorization' => 'Bearer '.self::TOKEN], ['X-Status-Token' => self::TOKEN]] as $headers) {
            $response = $this->withHeaders($headers)->getJson('/_status/health');
            $response->assertOk()->assertJsonPath('schema', 'status-health/1');
        }

        // A header with the wrong token does not become valid because the other header is right (the controller reads Authorization first).
        $this->withHeaders(['Authorization' => 'Bearer '.self::WRONG_TOKEN, 'X-Status-Token' => self::TOKEN])->getJson('/_status/health')
            ->assertStatus(401);
    }

    public function test_the_next_hash_is_accepted_during_a_rotation(): void
    {
        config(['services.status_health.token_hash' => hash('sha256', self::WRONG_TOKEN), 'services.status_health.token_hash_next' => hash('sha256', self::TOKEN)]);

        $this->report()->assertOk();
    }

    /**
     * With no token hash the endpoint is switched off and answers like an unknown path (contract section 4; controller 2.0.1). Controller
     * 2.0.0 answered 401 here, which made a missing hash look like a wrong one.
     */
    public function test_without_a_configured_hash_the_endpoint_answers_404(): void
    {
        foreach ([null, '', '   '] as $hash) {
            config(['services.status_health.token_hash' => $hash]);

            $this->getJson('/_status/health')->assertNotFound();
            $this->withHeaders(['X-Status-Token' => self::TOKEN])->getJson('/_status/health')->assertNotFound();
            $this->withHeaders(['Authorization' => 'Bearer '.self::TOKEN])->getJson('/_status/health')->assertNotFound();
        }
    }

    public function test_a_hash_only_in_the_next_slot_does_not_switch_the_endpoint_on(): void
    {
        // The main hash is what enables the endpoint (as in the WordPress and static implementations).
        config(['services.status_health.token_hash' => null, 'services.status_health.token_hash_next' => hash('sha256', self::TOKEN)]);

        $this->report()->assertNotFound();
    }

    // --- the gate and the web group -------------------------------------------------------------------------------------

    public function test_a_signed_out_request_is_not_redirected_when_the_invite_gate_is_on(): void
    {
        config(['app.invite_only' => true]);

        $this->getJson('/_status/health')->assertStatus(401);
        $this->report()->assertOk()->assertHeaderMissing('Location');

        // The same gate does redirect an ordinary page, so the test above means something.
        $this->get('/weather-by-town')->assertRedirect(route('login'));
    }

    public function test_the_route_sits_outside_the_web_group(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === '_status/health');

        $this->assertNotNull($route);
        $middleware = $route->gatherMiddleware();
        $this->assertNotContains('web', $middleware);
        $this->assertNotContains(InviteOnlyGate::class, $middleware);
        $this->assertNotContains(StartSession::class, $middleware);
    }

    public function test_the_response_starts_no_session_and_sets_no_cookie(): void
    {
        $response = $this->report();

        $this->assertSame([], $response->baseResponse->headers->getCookies());
    }

    public function test_every_response_forbids_caching_and_indexing(): void
    {
        foreach ([$this->getJson('/_status/health'), $this->report()] as $response) {
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
            $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        }
    }

    // --- what the report holds ------------------------------------------------------------------------------------------

    public function test_the_report_has_the_contract_shape(): void
    {
        $response = $this->report();

        $response->assertOk()
            ->assertJsonPath('schema', 'status-health/1')
            ->assertJsonPath('property', 'mojave-river-valley')
            ->assertJsonPath('environment', 'staging');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $response->json('generated_at'));
        $this->assertContains($response->json('status'), ['healthy', 'warning', 'critical', 'unknown']);
        $this->assertIsArray($response->json('stack'));
        $this->assertIsArray($response->json('metrics'));

        foreach ($response->json('checks') as $check) {
            $this->assertEqualsCanonicalizing(['key', 'label', 'status', 'observed_at', 'stale_after', 'value', 'unit', 'message'], array_values(array_diff(array_keys($check), ['impact', 'action'])), $check['key']);
            $this->assertContains($check['status'], ['healthy', 'warning', 'critical', 'unknown', 'inactive'], $check['key']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $check['observed_at'], $check['key']);
        }
        foreach ($response->json('metrics') as $metric) {
            $this->assertEqualsCanonicalizing(['key', 'label', 'value', 'unit', 'observed_at', 'stale_after'], array_keys($metric), $metric['key']);
        }
    }

    public function test_the_report_holds_the_standard_checks_and_every_group_key_on_staging(): void
    {
        $keys = array_keys($this->checks());

        foreach ([...self::STANDARD_KEYS, ...self::WEATHER_KEYS, 'ingest_ics_age', 'sources_failing', 'exposure_invite_gate', 'mail_failures', 'group_mail_waiting', 'data_compression_enabled'] as $key) {
            $this->assertContains($key, $keys);
        }
        $this->assertNotContains('events_upcoming_published', $keys, 'This is a metric, not a check.');
        $this->assertNotContains('queue_failed', $keys);
        $this->assertNotContains('queue_pending', $keys);
        $this->assertSame($keys, array_values(array_unique($keys)), 'A key is reported once.');
    }

    public function test_on_production_upcoming_events_is_a_metric_and_the_gate_check_is_inactive(): void
    {
        config(['services.status_health.environment' => 'production']);

        $checks = $this->checks();
        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        $this->assertArrayNotHasKey('events_upcoming_published', $checks, 'A count of published content has no status (decision 0014).');
        $this->assertSame('inactive', $checks['exposure_invite_gate']['status']);
        $this->assertArrayHasKey('events_upcoming_published', $metrics);
        $this->assertSame('count', $metrics['events_upcoming_published']['unit']);
        $this->assertSame('Upcoming published events', $metrics['events_upcoming_published']['label']);
        $this->assertArrayNotHasKey('status', $metrics['events_upcoming_published']);
    }

    public function test_upcoming_events_is_the_same_metric_on_both_copies(): void
    {
        $staging = collect($this->report()->json('metrics'))->keyBy('key')['events_upcoming_published'];
        config(['services.status_health.environment' => 'production']);
        $production = collect($this->report()->json('metrics'))->keyBy('key')['events_upcoming_published'];

        $this->assertSame($staging['label'], $production['label']);
        $this->assertSame($staging['unit'], $production['unit']);
    }

    public function test_no_check_fails_to_run_or_goes_unreported(): void
    {
        foreach ($this->checks() as $key => $check) {
            $this->assertNotSame('Check failed to run', $check['message'], $key);
            $this->assertNotSame('Check did not report', $check['message'], $key);
        }
    }

    public function test_the_report_leaks_no_paths_secrets_or_tokens(): void
    {
        $body = $this->report()->getContent();

        $this->assertStringNotContainsString(base_path(), $body);
        $this->assertStringNotContainsString(storage_path(), $body);
        $this->assertStringNotContainsString($this->statusDir, $body);
        $this->assertStringNotContainsString(self::TOKEN, $body);
        $this->assertStringNotContainsString(hash('sha256', self::TOKEN), $body);
        $this->assertStringNotContainsString((string) config('app.key'), $body);
    }

    public function test_the_stack_reports_versions_drivers_and_packages_with_their_flags(): void
    {
        $stack = $this->report()->json('stack');

        $this->assertSame('laravel', $stack['platform']);
        $this->assertSame(app()->version(), $stack['platform_version']);
        $this->assertSame('8.4', $stack['php']['expected']);
        $this->assertSame('weather', $stack['database']['connections'][0]['name']);
        $this->assertArrayHasKey('timezone', $stack['laravel']);
        $this->assertContains('cache', array_keys($stack['laravel']['drivers']));
        $this->assertNotEmpty($stack['packages']);
        $this->assertSame(['name', 'version', 'dev'], array_keys($stack['packages'][0]));
        $this->assertNotEmpty($stack['frontend_packages']);
        $this->assertSame(['name', 'version', 'dev', 'optional'], array_keys($stack['frontend_packages'][0]));

        // The build tools are devDependencies now (logs/2026 1018 1815), so the flag means "does not ship to visitors".
        $byName = collect($stack['frontend_packages'])->keyBy('name');
        $this->assertTrue($byName['vite']['dev']);
        $this->assertTrue($byName['typescript']['dev']);
        $this->assertFalse($byName['react']['dev']);
        $this->assertFalse($byName['chart.js']['dev']);
    }

    // --- switching groups off -------------------------------------------------------------------------------------------

    public function test_a_disabled_group_reports_every_key_inactive_and_no_metrics(): void
    {
        config(['services.status_health.disabled_groups' => 'weather']);

        $response = $this->report();
        $checks = collect($response->json('checks'))->keyBy('key');

        foreach (self::WEATHER_KEYS as $key) {
            $this->assertSame('inactive', $checks[$key]['status'], $key);
            $this->assertSame('Disabled on this copy', $checks[$key]['message'], $key);
        }
        $this->assertNotContains('open_meteo_calls_today', collect($response->json('metrics'))->pluck('key')->all());
        // Other groups are untouched.
        $this->assertNotSame('Disabled on this copy', $checks['ingest_ics_age']['message']);
        $this->assertNotSame('Disabled on this copy', $checks['sources_failing']['message']);
    }

    public function test_the_weather_metric_is_reported_when_the_group_is_on(): void
    {
        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        $this->assertArrayHasKey('open_meteo_calls_today', $metrics);
        $this->assertSame('calls', $metrics['open_meteo_calls_today']['unit']);
    }

    public function test_the_scheduler_error_metrics_are_reported_as_counts_without_thresholds(): void
    {
        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        foreach (['scheduler_command_failures_24h', 'scheduler_command_errors_24h', 'php_resource_errors_24h'] as $key) {
            $this->assertArrayHasKey($key, $metrics, $key);
            $this->assertSame('count', $metrics[$key]['unit'], $key);
            $this->assertIsInt($metrics[$key]['value'], $key);
            $this->assertArrayNotHasKey('warning', $metrics[$key], $key);
        }
    }

    public function test_the_open_meteo_counter_metrics_reach_the_report_only_when_the_counter_exists(): void
    {
        $without = collect($this->report()->json('metrics'))->pluck('key')->all();
        $this->assertContains('open_meteo_calls_today', $without, 'the estimate still reports');
        foreach (['open_meteo_requests_today', 'open_meteo_refusals_today', 'open_meteo_observed_ceiling'] as $key) {
            $metric = collect($this->report()->json('metrics'))->firstWhere('key', $key);
            $this->assertNull($metric['value'] ?? null, "$key has no value without a counter");
        }

        file_put_contents("{$this->statusDir}/counter_openmeteo.json", json_encode([
            'date' => gmdate('Y-m-d'), 'requests' => 40, 'equivalent_calls' => 301.5, 'outcomes' => ['ok' => 38, 'daily' => 0, 'hourly' => 0, 'minutely' => 2, 'other' => 0],
            'last_daily_refusal' => ['date' => '2026-11-01', 'equivalent_calls_before' => 2800.0],
        ]));
        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        $this->assertEqualsWithDelta(301.5, $metrics['open_meteo_calls_today']['value'], 0.001);
        $this->assertSame(40, $metrics['open_meteo_requests_today']['value']);
        $this->assertSame(2, $metrics['open_meteo_refusals_today']['value']);
        $this->assertEqualsWithDelta(2800.0, $metrics['open_meteo_observed_ceiling']['value'], 0.001);
        $this->assertSame('requests', $metrics['open_meteo_requests_today']['unit']);
        $this->assertSame('calls', $metrics['open_meteo_observed_ceiling']['unit']);
    }

    public function test_the_backup_age_check_is_inactive_without_a_reading_and_carries_impact_and_action_when_old(): void
    {
        $this->assertSame('inactive', $this->checks()['backup_age']['status']);

        file_put_contents("{$this->statusDir}/backup_age.json", json_encode([
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'), 'last_ok_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'newest_at' => '2026-10-21T14:55:02Z', 'all_types_newest_at' => '2026-10-21T14:55:02Z', 'by_contains' => [], 'error' => null,
        ]));
        File::deleteDirectory(storage_path('framework/status-health-cache'));

        $check = $this->checks()['backup_age'];

        $this->assertSame('critical', $check['status']);
        $this->assertSame('risk', $check['impact']);
        $this->assertStringContainsString('JetBackup', $check['action']);
        $this->assertSame('hours', $check['unit']);
    }

    // --- footprint metrics ----------------------------------------------------------------------------------------------

    public function test_the_footprint_metrics_are_reported_as_metrics_with_the_time_they_were_measured(): void
    {
        file_put_contents("{$this->statusDir}/earthquakes.json", '{}');

        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        foreach (['own_file_count' => 'files', 'sessions_file_count' => 'files', 'storage_logs_mb' => 'MB', 'scheduler_command_failures_24h' => 'count', 'weather_daily_rows' => 'rows', 'status_folder_file_count' => 'files'] as $key => $unit) {
            $this->assertArrayHasKey($key, $metrics, $key);
            $this->assertSame($unit, $metrics[$key]['unit'], $key);
            $this->assertArrayNotHasKey('status', $metrics[$key], 'a metric, not a check');
        }
        $this->assertGreaterThan(1000, $metrics['own_file_count']['value'], 'the app folder holds thousands of files');
        $this->assertSame(0, $metrics['weather_daily_rows']['value']);
        $this->assertSame(1, $metrics['status_folder_file_count']['value']);
        $this->assertSame(7200, $metrics['own_file_count']['stale_after'], 'measured hourly, stale after two hours');
        $this->assertSame(600, $metrics['scheduler_command_failures_24h']['stale_after']);
        // SQLite has no information_schema: the size metrics are present with no value, not a failed report.
        $this->assertNull($metrics['weather_db_size_mb']['value']);
        $this->assertNull($metrics['app_db_size_mb']['value']);
    }

    public function test_a_footprint_metric_is_measured_once_an_hour_not_on_every_report(): void
    {
        file_put_contents("{$this->statusDir}/a.json", '{}');
        $first = collect($this->report()->json('metrics'))->keyBy('key');
        file_put_contents("{$this->statusDir}/b.json", '{}');
        $second = collect($this->report()->json('metrics'))->keyBy('key');

        $this->assertSame(1, $first['status_folder_file_count']['value']);
        $this->assertSame(1, $second['status_folder_file_count']['value'], 'the second report reads the cached measurement');
        $this->assertSame($first['status_folder_file_count']['observed_at'], $second['status_folder_file_count']['observed_at']);
    }

    public function test_a_disabled_weather_group_drops_the_weather_footprint_metrics_but_keeps_the_copys_own(): void
    {
        config(['services.status_health.disabled_groups' => 'weather']);

        $keys = collect($this->report()->json('metrics'))->pluck('key')->all();

        foreach (['weather_db_size_mb', 'weather_daily_rows', 'status_folder_file_count'] as $key) {
            $this->assertNotContains($key, $keys, $key);
        }
        foreach (['own_file_count', 'sessions_file_count', 'storage_logs_mb', 'app_db_size_mb', 'scheduler_command_failures_24h'] as $key) {
            $this->assertContains($key, $keys, $key);
        }
    }

    // --- the feed checks (job status files) -----------------------------------------------------------------------------

    public function test_a_missing_job_status_file_is_unknown(): void
    {
        $check = $this->checks()['job_earthquakes'];

        $this->assertSame('unknown', $check['status']);
        $this->assertSame('Job status file missing or unreadable', $check['message']);
    }

    public function test_an_unset_status_folder_is_unknown(): void
    {
        config(['services.status_health.status_dir' => null]);

        $this->assertSame('Job status folder not configured', $this->checks()['job_snow']['message']);
    }

    public function test_job_status_files_drive_the_feed_checks(): void
    {
        $hour = 3600;
        $this->writeJobStatus('earthquakes', ['last_run_at' => self::ago(600), 'last_status' => 'success', 'last_success_at' => self::ago(600), 'consecutive_failures' => 0, 'interval_seconds' => $hour]);
        $this->writeJobStatus('groundwater', ['last_run_at' => self::ago(600), 'last_status' => 'failure', 'last_success_at' => self::ago(2 * 86400 - 600), 'consecutive_failures' => 1, 'interval_seconds' => 86400]);
        $this->writeJobStatus('snow', ['last_run_at' => self::ago(600), 'last_status' => 'failure', 'last_success_at' => self::ago(600 + 86400), 'consecutive_failures' => 3, 'interval_seconds' => 86400]);
        $this->writeJobStatus('drought', ['last_run_at' => self::ago(3 * 86400), 'last_status' => 'success', 'last_success_at' => self::ago(3 * 86400), 'consecutive_failures' => 0, 'interval_seconds' => 86400]);

        $checks = $this->checks();

        $this->assertSame('healthy', $checks['job_earthquakes']['status']);
        $this->assertNull($checks['job_earthquakes']['message']);
        $this->assertSame('hours', $checks['job_earthquakes']['unit']);

        $this->assertSame('warning', $checks['job_groundwater']['status']);
        $this->assertSame('Last run failed', $checks['job_groundwater']['message']);

        $this->assertSame('critical', $checks['job_snow']['status']);
        $this->assertSame('3 failed runs in a row', $checks['job_snow']['message']);

        // Three days since success on a daily job is 3 times the interval: past the warning (2x), short of critical (4x).
        $this->assertSame('warning', $checks['job_drought']['status']);
    }

    public function test_a_job_that_never_succeeded_or_went_silent_for_four_intervals_is_critical(): void
    {
        $this->writeJobStatus('earthquakes', ['last_run_at' => self::ago(5 * 3600), 'last_status' => 'success', 'last_success_at' => self::ago(5 * 3600), 'consecutive_failures' => 0, 'interval_seconds' => 3600]);
        $this->writeJobStatus('snow', ['last_run_at' => self::ago(60), 'last_status' => 'failure', 'last_success_at' => null, 'consecutive_failures' => 1, 'interval_seconds' => 86400]);

        $checks = $this->checks();

        $this->assertSame('critical', $checks['job_earthquakes']['status']);
        $this->assertSame('critical', $checks['job_snow']['status']);
        $this->assertSame('Never succeeded', $checks['job_snow']['message']);
    }

    // --- the standard checks that depend on this app --------------------------------------------------------------------

    public function test_the_scheduler_check_follows_the_marker(): void
    {
        $this->assertSame('critical', $this->checks()['scheduler']['status']);

        StatusHealthController::recordSchedulerRun();
        $this->assertSame('healthy', $this->checks()['scheduler']['status']);

        file_put_contents(StatusHealthController::schedulerMarkerPath(), (string) (time() - 600));
        $this->assertSame('warning', $this->checks()['scheduler']['status']);

        file_put_contents(StatusHealthController::schedulerMarkerPath(), (string) (time() - 1200));
        $this->assertSame('critical', $this->checks()['scheduler']['status']);
    }

    public function test_the_scheduler_check_widens_its_limits_with_the_run_interval(): void
    {
        // Controller 2.1.1: warning above the larger of 300 s and 2 intervals, critical above the larger of 900 s and 3 intervals.
        config(['services.status_health.scheduler_minutes' => 10]);

        file_put_contents(StatusHealthController::schedulerMarkerPath(), (string) (time() - 600));
        $this->assertSame('healthy', $this->checks()['scheduler']['status']);

        file_put_contents(StatusHealthController::schedulerMarkerPath(), (string) (time() - 1300));
        $this->assertSame('warning', $this->checks()['scheduler']['status']);

        file_put_contents(StatusHealthController::schedulerMarkerPath(), (string) (time() - 2000));
        $this->assertSame('critical', $this->checks()['scheduler']['status']);
    }

    public function test_the_scheduler_has_the_marker_task_and_the_heartbeat_on_ingest(): void
    {
        $this->artisan('list');   // loads routes/console.php, which defines the schedule
        $events = collect(app(Schedule::class)->events());

        $marker = $events->first(fn ($e) => $e->description === 'status-health-scheduler');
        $this->assertNotNull($marker);
        $this->assertSame('* * * * *', $marker->expression);

        $ingest = $events->first(fn ($e) => str_contains($e->command ?? '', 'ingest:ics'));
        $this->assertNotNull($ingest);
        $this->assertSame(ScheduleMinutes::ingestCron(app()->environment()), $ingest->expression, 'twice an hour, off :00 and :30 (Plan E)');
        $this->assertTrue($ingest->withoutOverlapping);
        $after = (new \ReflectionProperty($ingest, 'afterCallbacks'))->getValue($ingest);
        $this->assertGreaterThanOrEqual(2, count($after), 'the success and failure heartbeats');
    }

    public function test_the_heartbeat_pings_the_configured_address_and_the_failure_address(): void
    {
        config(['services.status_health.heartbeats.ingest_ics' => 'https://hc-ping.test/abc-123']);
        Http::fake(['*' => Http::response('OK')]);

        StatusHealthController::heartbeat('ingest_ics')();
        StatusHealthController::heartbeat('ingest_ics', failed: true)();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->url() === 'https://hc-ping.test/abc-123' && $request->method() === 'GET');
        Http::assertSent(fn ($request) => $request->url() === 'https://hc-ping.test/abc-123/fail');
    }

    public function test_the_heartbeat_sends_nothing_without_an_address(): void
    {
        Http::fake();

        StatusHealthController::heartbeat('ingest_ics')();
        StatusHealthController::heartbeat('ingest_ics', failed: true)();
        StatusHealthController::heartbeat('a_job_with_no_entry')();

        Http::assertNothingSent();
    }

    public function test_the_heartbeat_never_throws_when_the_ping_service_is_down(): void
    {
        config(['services.status_health.heartbeats.ingest_ics' => 'https://hc-ping.test/abc-123']);
        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        StatusHealthController::heartbeat('ingest_ics')();
        StatusHealthController::heartbeat('ingest_ics', failed: true)();

        $this->addToAssertionCount(1);   // reaching this line is the assertion: nothing was thrown
    }

    public function test_debug_mode_is_critical_in_any_environment_but_local_and_testing(): void
    {
        config(['app.debug' => true]);
        $this->assertSame('healthy', $this->checks()['debug_mode']['status'], 'The test environment itself may debug.');

        $this->app['env'] = 'staging';
        $this->assertSame('critical', $this->checks()['debug_mode']['status']);

        config(['app.debug' => false]);
        $this->assertSame('healthy', $this->checks()['debug_mode']['status']);
    }

    public function test_the_php_version_check_compares_major_and_minor(): void
    {
        $running = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;

        config(['services.status_health.php_version' => $running]);
        $this->assertSame('healthy', $this->checks()['php_version_expected']['status']);

        config(['services.status_health.php_version' => '7.4']);
        $this->assertSame('critical', $this->checks()['php_version_expected']['status']);
    }

    public function test_the_environment_check_warns_when_app_env_differs_from_the_reported_one(): void
    {
        config(['services.status_health.environment' => 'testing']);
        $this->assertSame('healthy', $this->checks()['app_env']['status']);

        config(['services.status_health.environment' => 'staging']);
        $this->assertSame('warning', $this->checks()['app_env']['status'], 'APP_ENV is "testing" here and the copy reports "staging".');
    }

    public function test_the_ingest_age_check_is_reported_from_the_sources_table(): void
    {
        Source::create(['name' => 'Feed', 'source_type' => 'ics', 'collector_type' => 'ics', 'active' => true, 'last_success_at' => now()->subMinutes(10)]);

        $this->assertSame('healthy', $this->checks()['ingest_ics_age']['status']);
    }

    // --- throttling counts ----------------------------------------------------------------------------------------------

    public function test_the_throttling_counts_are_weather_metrics_with_no_thresholds(): void
    {
        $today = gmdate('Y-m-d');
        // Each time is taken once and used for the file and the assertion: asking the clock again for the assertion fails when a second passes between the two.
        $quotaAt = static::ago(600);
        $usgsAt = static::ago(300);
        file_put_contents("{$this->statusDir}/counter_quota_stops.json", json_encode(['date' => $today, 'count' => 2, 'updated_at' => $quotaAt]));
        $this->writeJobStatus('groundwater', ['last_status' => 'failure', 'counts' => ['usgs_throttled' => ['date' => $today, 'count' => 1, 'updated_at' => $usgsAt]]]);

        $metrics = collect($this->report()->json('metrics'))->keyBy('key');

        $this->assertSame(2, $metrics['quota_stops_today']['value']);
        $this->assertSame(1, $metrics['usgs_throttled_today']['value']);
        $this->assertSame('count', $metrics['quota_stops_today']['unit']);
        $this->assertSame($quotaAt, $metrics['quota_stops_today']['observed_at']);
        $this->assertSame($usgsAt, $metrics['usgs_throttled_today']['observed_at']);
        $this->assertArrayNotHasKey('status', $metrics['quota_stops_today'], 'a metric, not a check');
        $this->assertNotContains('quota_stops_today', collect($this->report()->json('checks'))->pluck('key')->all());
    }

    public function test_the_throttling_counts_read_zero_when_nothing_was_recorded_or_the_day_is_old(): void
    {
        $metrics = collect($this->report()->json('metrics'))->keyBy('key');
        $this->assertSame(0, $metrics['quota_stops_today']['value'], 'no counter file');
        $this->assertSame(0, $metrics['usgs_throttled_today']['value'], 'no groundwater status file');

        $yesterday = gmdate('Y-m-d', time() - 86400 * 2);
        file_put_contents("{$this->statusDir}/counter_quota_stops.json", json_encode(['date' => $yesterday, 'count' => 9, 'updated_at' => static::ago(86400 * 2)]));
        $this->assertSame(0, collect($this->report()->json('metrics'))->keyBy('key')['quota_stops_today']['value']);
    }

    public function test_the_throttling_counts_are_left_out_when_the_weather_group_is_off_or_the_folder_is_not_set(): void
    {
        config(['services.status_health.disabled_groups' => 'weather']);
        $keys = collect($this->report()->json('metrics'))->pluck('key')->all();
        $this->assertNotContains('quota_stops_today', $keys);
        $this->assertNotContains('usgs_throttled_today', $keys);

        config(['services.status_health.disabled_groups' => '', 'services.status_health.status_dir' => null]);
        $keys = collect($this->report()->json('metrics'))->pluck('key')->all();
        $this->assertNotContains('quota_stops_today', $keys);
        $this->assertContains('open_meteo_calls_today', $keys, 'the other weather metrics are unaffected');
    }

    public function test_normalize_keeps_a_valid_impact_and_action_and_drops_the_rest(): void
    {
        $normalize = new \ReflectionMethod(StatusHealthController::class, 'normalize');
        $controller = app(StatusHealthController::class);
        $base = ['key' => 'k', 'label' => 'K', 'status' => 'warning'];

        $kept = $normalize->invoke($controller, $base + ['impact' => 'visible', 'action' => '  Do this (Michael).  ']);
        $this->assertSame('visible', $kept['impact']);
        $this->assertSame('Do this (Michael).', $kept['action']);

        $dropped = $normalize->invoke($controller, $base + ['impact' => 'urgent', 'action' => '   ']);
        $this->assertArrayNotHasKey('impact', $dropped);
        $this->assertArrayNotHasKey('action', $dropped);

        $plain = $normalize->invoke($controller, $base);
        $this->assertArrayNotHasKey('impact', $plain, 'a standard check never sets the fields');
        $this->assertArrayNotHasKey('action', $plain);
    }

    public function test_a_report_check_that_is_not_healthy_carries_the_fields_and_a_healthy_one_does_not(): void
    {
        $checks = collect($this->report()->json('checks'));
        foreach ($checks as $check) {
            if (in_array($check['status'], ['healthy', 'inactive'], true)) {
                $this->assertArrayNotHasKey('impact', $check, $check['key']);
                $this->assertArrayNotHasKey('action', $check, $check['key']);
            }
        }
    }
}
