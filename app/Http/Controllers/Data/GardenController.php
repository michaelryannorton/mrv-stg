<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Data\Concerns\CompressesJson;
use App\Support\Weather\GardenSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Frost, winter cold, topsoil warmth, water use and soils of one community, for Garden & Grow (App\Support\Weather\GardenSummary). */
class GardenController extends Controller
{
    use CompressesJson;

    public function __invoke(Request $request, int $city, GardenSummary $summary): Response
    {
        abort_unless(GardenSummary::has($city), 404);
        $answer = $summary->read($city);
        abort_if($answer === null, 503);

        return $this->jsonAnswer($request, $answer, ['Cache-Control' => 'max-age=3600, private']);
    }
}
