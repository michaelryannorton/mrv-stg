<?php

namespace App\Console\Commands;

use App\Support\HolidayLights;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Reads the Holiday Light Tour's Google map and saves its places. A read that fails or finds nothing keeps the last copy. */
class SyncHolidayLights extends Command
{
    protected $signature = 'holiday:sync';

    protected $description = 'Read the Holiday Light Tour map and save its places for the Holiday Lights page';

    public function handle(HolidayLights $lights): int
    {
        try {
            $response = Http::timeout(30)->get(HolidayLights::exportUrl());
        } catch (Throwable $e) {
            return $this->keep('the map could not be reached ('.class_basename($e).')');
        }

        if (! $response->successful() || strlen($response->body()) > 2_000_000) {
            return $this->keep("the map answered {$response->status()}");
        }

        $places = $lights->parse($response->body());
        if ($places === []) {
            return $this->keep('the answer held no places');
        }

        $lights->store($places);
        $this->info('Saved '.count($places).' places.');

        return self::SUCCESS;
    }

    private function keep(string $reason): int
    {
        $this->error("Kept the previous copy: {$reason}.");

        return self::FAILURE;
    }
}
