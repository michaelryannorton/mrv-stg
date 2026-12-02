<?php

namespace App\Console\Commands;

use App\Services\Monitoring\Healthchecks;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Read only. Prints this project's Healthchecks.io checks (status, last ping, next ping) and, for each, the times it changed to down
 * since a given UTC time. Makes GET requests only, writes nothing, and never prints the API key.
 */
class HealthchecksReport extends Command
{
    protected $signature = 'healthchecks:report {--since= : UTC time such as "2026-11-23 00:37" (default: 24 hours ago)}';

    protected $description = 'Read-only: Healthchecks.io checks and their down events since a time (UTC)';

    public function handle(Healthchecks $healthchecks): int
    {
        $now = CarbonImmutable::now('UTC');
        try {
            $since = $this->option('since') ? CarbonImmutable::parse((string) $this->option('since'), 'UTC')->utc() : $now->subDay();
        } catch (\Throwable) {
            $this->error('The time after --since was not understood. Use UTC, for example "2026-11-23 00:37".');

            return self::INVALID;
        }

        $this->line('Read at '.$now->format('Y-m-d H:i:s').' UTC; down events since '.$since->format('Y-m-d H:i:s').' UTC.');
        $checks = $healthchecks->checks();
        if ($checks === null) {
            $this->error('Healthchecks.io was not read: '.$healthchecks->failure.'.');

            return self::FAILURE;
        }

        $rows = [];
        $details = [];
        foreach ($checks as $check) {
            $flips = $healthchecks->flips($check['id'], $since);
            $down = $flips === null ? null : Healthchecks::downTimes($flips);
            $rows[] = [
                $check['name'], $check['status'], $check['period'], $check['last_ping'] ?? '-', $check['next_ping'] ?? '-',
                $check['grace_seconds'] === null ? '-' : (string) $check['grace_seconds'],
                $down === null ? 'not read ('.$healthchecks->failure.')' : (string) count($down),
            ];
            if ($down) {
                $details[$check['name']] = $down;
            }
        }
        $this->table(['Check', 'Status', 'Period', 'Last ping (UTC)', 'Next ping (UTC)', 'Grace (s)', 'Down events'], $rows);
        foreach ($details as $name => $times) {
            $this->line($name.': down at (UTC) '.implode(', ', $times));
        }

        return self::SUCCESS;
    }
}
