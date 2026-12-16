<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\PlaceLookup;
use App\Services\Places\Geocoder;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Gives a map point to a group's coming events whose place a leader typed (EVT-012). The point is shown only to the
 * members who are told the address. An event that keeps its place back is never sent to the service, and a point
 * is removed when the address is taken away or kept back. Each address is asked once (place_lookups).
 */
class LocateGroupEvents extends Command
{
    protected $signature = 'groups:locate-events {--limit=20 : The most addresses to ask the geocoder in one run}';

    protected $description = 'Look up a map point for the typed places of groups\' coming events';

    private const STOP_AFTER = 3;

    private const RETRY_ERROR_HOURS = 6;

    private const RETRY_UNMATCHED_DAYS = 30;

    public function handle(Geocoder $geocoder): int
    {
        if (! config('groups.locate_typed_places')) {
            $this->info('Typed places are not looked up (groups.locate_typed_places is off).');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $asked = $located = $failures = 0;

        $events = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('settings')->whereNotNull('community_group_id')->upcoming()
            ->where(fn ($query) => $query->whereNotNull('address_override')->orWhereNotNull('latitude'))
            ->orderBy('start_at')->limit(500)->get();

        foreach ($events as $event) {
            $address = trim(preg_replace('/\s+/u', ' ', (string) $event->address_override));
            $hidden = (bool) $event->settings?->hide_location || $address === '' || ! preg_match('/\d/', $address);
            if ($hidden) {
                if ($event->latitude !== null) {
                    $event->forceFill(['latitude' => null, 'longitude' => null])->saveQuietly();
                }

                continue;
            }

            $key = mb_substr(mb_strtolower($address), 0, 400);
            $lookup = PlaceLookup::where('lookup_key', $key)->first();
            if (($lookup === null || $this->isDue($lookup, $geocoder->name())) && $asked < $limit && $failures < self::STOP_AFTER) {
                if ($asked > 0) {
                    Sleep::for(300)->milliseconds();
                }
                $asked++;
                try {
                    $found = $geocoder->locate($address);
                    $values = $found === null ? ['status' => 'not_matched', 'latitude' => null, 'longitude' => null, 'matched_address' => null] : ['status' => 'matched', ...$found];
                    $failures = 0;
                } catch (Throwable $e) {
                    $this->error('  One address could not be asked: '.$e->getMessage());
                    $values = ['status' => 'error'];
                    $failures++;
                }
                $lookup = PlaceLookup::updateOrCreate(['lookup_key' => $key], [
                    'street' => mb_substr($address, 0, 250), 'attempts' => ($lookup->attempts ?? 0) + 1, 'looked_up_at' => now(),
                    'provider' => $geocoder->name(), ...$values,
                ]);
            }

            $point = $lookup?->status === 'matched' ? [(float) $lookup->latitude, (float) $lookup->longitude] : [null, null];
            if ($point[0] !== ($event->latitude === null ? null : (float) $event->latitude) || $point[1] !== ($event->longitude === null ? null : (float) $event->longitude)) {
                $event->forceFill(['latitude' => $point[0], 'longitude' => $point[1]])->saveQuietly();
                $located += $point[0] === null ? 0 : 1;
            }
        }

        $this->info("Addresses asked: {$asked}. Events given a point: {$located}.");

        return $failures >= self::STOP_AFTER ? self::FAILURE : self::SUCCESS;
    }

    private function isDue(PlaceLookup $lookup, string $provider): bool
    {
        if ($lookup->status !== 'matched' && $lookup->provider !== $provider) {
            return true;
        }

        return match ($lookup->status) {
            'matched' => false,
            'error' => $lookup->looked_up_at->lt(now()->subHours(self::RETRY_ERROR_HOURS)),
            default => $lookup->looked_up_at->lt(now()->subDays(self::RETRY_UNMATCHED_DAYS)),
        };
    }
}
