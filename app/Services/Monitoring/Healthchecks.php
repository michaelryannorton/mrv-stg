<?php

namespace App\Services\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Read-only access to this project's Healthchecks.io checks (Management API v3, docs: healthchecks.io/docs/api/).
 *
 * A read-only key may call only: list checks, one check, a check's flips and the badges. It never receives a check's uuid or ping
 * address, only its `unique_key`, and may not read the ping log. This class uses the first and third of those. The key is read from
 * config('services.healthchecks.api_key') and is sent only in the X-Api-Key header; it is never put in an address, a log line, an
 * exception message or a return value. Every method returns null when the service is not configured or cannot be reached (and
 * remembers a short reason without the response body in $failure), so a caller can report "unknown" and never throws.
 *
 * The API asks clients to stay below 100 requests a minute; a report makes one request for the list and one for each check.
 */
class Healthchecks
{
    /** @var ?string A short reason for the last null answer: "not configured", "HTTP 401", "unreachable". No body, no key. */
    public ?string $failure = null;

    public function configured(): bool
    {
        return is_string(config('services.healthchecks.api_key')) && config('services.healthchecks.api_key') !== '';
    }

    /**
     * Every check of the key's project, normalized. Times are UTC ISO 8601 strings or null.
     *
     * @return ?list<array{name: string, slug: string, id: string, status: string, last_ping: ?string, next_ping: ?string, grace_seconds: ?int, period: string, n_pings: int, tags: string}>
     */
    public function checks(): ?array
    {
        $body = $this->get('/checks/');
        if ($body === null || ! isset($body['checks']) || ! is_array($body['checks'])) {
            $this->failure ??= 'unexpected answer';

            return null;
        }

        return array_values(array_map(fn (array $check) => [
            'name' => (string) ($check['name'] ?? ''),
            'slug' => (string) ($check['slug'] ?? ''),
            // A read-only key gets unique_key; a read-write key gets uuid. The flips address accepts either.
            'id' => (string) ($check['unique_key'] ?? $check['uuid'] ?? ''),
            'status' => (string) ($check['status'] ?? 'unknown'),
            'last_ping' => $this->utc($check['last_ping'] ?? null),
            'next_ping' => $this->utc($check['next_ping'] ?? null),
            'grace_seconds' => isset($check['grace']) ? (int) $check['grace'] : null,
            'period' => isset($check['schedule']) ? 'cron '.$check['schedule'] : (isset($check['timeout']) ? ((int) $check['timeout']).' s' : ''),
            'n_pings' => (int) ($check['n_pings'] ?? 0),
            'tags' => (string) ($check['tags'] ?? ''),
        ], array_filter($body['checks'], 'is_array')));
    }

    /**
     * A check's status changes since a time, oldest first: each `up` is true for a change to up, false for a change to down.
     *
     * @return ?list<array{at: string, up: bool}>
     */
    public function flips(string $id, CarbonImmutable $since): ?array
    {
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]+$/', $id)) {
            $this->failure = 'bad check id';

            return null;
        }
        $body = $this->get('/checks/'.$id.'/flips/', ['start' => $since->getTimestamp()]);
        // The service answers {"flips": [...]} (seen on 2026-12-02); a bare list is accepted too.
        $list = is_array($body) && array_key_exists('flips', $body) ? $body['flips'] : $body;
        if ($list === null || ! is_array($list) || ! array_is_list($list)) {
            $this->failure ??= 'unexpected answer';

            return null;
        }
        $flips = [];
        foreach ($list as $flip) {
            if (is_array($flip) && isset($flip['timestamp'])) {
                $flips[] = ['at' => $this->utc($flip['timestamp']) ?? '', 'up' => (int) ($flip['up'] ?? 0) === 1];
            }
        }
        usort($flips, fn (array $a, array $b) => strcmp($a['at'], $b['at']));

        return $flips;
    }

    /** The times (UTC) at which a list of flips changed to down. */
    public static function downTimes(array $flips): array
    {
        return array_values(array_map(fn (array $flip) => $flip['at'], array_filter($flips, fn (array $flip) => ! $flip['up'])));
    }

    private function get(string $path, array $query = []): ?array
    {
        $this->failure = null;
        if (! $this->configured()) {
            $this->failure = 'not configured';

            return null;
        }
        try {
            $response = $this->client()->get(rtrim((string) config('services.healthchecks.base_url'), '/').$path, $query);
        } catch (ConnectionException) {
            $this->failure = 'unreachable';

            return null;
        } catch (\Throwable) {
            $this->failure = 'error';

            return null;
        }
        if (! $response->successful()) {
            $this->failure = 'HTTP '.$response->status();

            return null;
        }
        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders(['X-Api-Key' => (string) config('services.healthchecks.api_key')])
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(8);
    }

    private function utc(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
