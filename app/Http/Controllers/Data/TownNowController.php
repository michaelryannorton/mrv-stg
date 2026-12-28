<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Support\Weather\TownNow;
use Illuminate\Http\JsonResponse;

/** The reading, alerts and forecast of one community, for the Weather by Town page (App\Support\Weather\TownNow). */
class TownNowController extends Controller
{
    public function __invoke(int $city, TownNow $now): JsonResponse
    {
        abort_unless($now->has($city), 404);

        return response()->json($now->for($city))->header('Cache-Control', 'no-store');
    }
}
