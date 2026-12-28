<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Data\Concerns\CompressesJson;
use App\Support\Weather\TownNow;
use App\Support\Weather\ValleySummary;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The 36 communities together, for the Overview page: what is usual (App\Support\Weather\ValleySummary) and this week's forecast. */
class ValleyController extends Controller
{
    use CompressesJson;

    /** Days of usual values sent with the forecast, which reaches seven days and the night after. */
    private const DAYS = 9;

    public function summary(Request $request, ValleySummary $summary): Response
    {
        $page = $summary->read()['page'];
        abort_if($page === null, 503);

        return $this->jsonAnswer($request, $page, ['Cache-Control' => 'max-age=3600, private']);
    }

    public function week(Request $request, ValleySummary $summary, TownNow $now): Response
    {
        $usual = $summary->read()['usual'];
        $from = now('America/Los_Angeles')->startOfDay();
        $slots = array_map(fn (int $n) => ValleySummary::slot($from->copy()->addDays($n)->toDateString()), range(0, self::DAYS - 1));
        ['forecasts' => $forecasts, 'alerts' => $alerts] = $now->everyTown();

        $towns = [];
        foreach ($forecasts as $id => $periods) {
            $towns[$id] = ['forecast' => $periods, 'usual' => array_map(fn (int $s) => [$usual[$id]['hi'][$s] ?? null, $usual[$id]['lo'][$s] ?? null], $slots)];
        }

        return $this->jsonAnswer($request, ['from' => $from->toDateString(), 'towns' => $towns, 'alerts' => $alerts], ['Cache-Control' => 'no-store']);
    }
}
