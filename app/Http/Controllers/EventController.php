<?php

namespace App\Http\Controllers;

use App\Models\Audience;
use App\Models\Category;
use App\Models\Event;
use App\Services\CalendarRangeCalculator;
use App\Support\PublicEventCard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public events page. It sends every event a view can show; searching, filtering, sorting and
 * distances happen in the browser (resources/js/lib/events-browse.ts), so those choices, a visitor's
 * ZIP code and location included, are never read here. Revisit above about 3,000 events.
 */
class EventController extends Controller
{
    /** Cards (`list`), table and map show what is coming; day, week and month show their own dates. */
    private const UPCOMING_VIEWS = ['list', 'table', 'map'];

    public function index(Request $request): Response
    {
        $input = $request->validate([
            'view' => 'nullable|in:list,table,map,day,week,month',
            'date' => 'nullable|date',
        ]);

        $view = $input['view'] ?? 'list';
        $query = Event::published()->with(PublicEventCard::RELATIONS)->orderBy('start_at')->orderBy('id');
        $calendar = null;

        if (in_array($view, self::UPCOMING_VIEWS, true)) {
            // Events that are over stay in the day, week and month views only.
            $query->upcoming();
        } else {
            $anchor = isset($input['date'])
                ? CarbonImmutable::parse($input['date'], 'America/Los_Angeles')->startOfDay()
                : CarbonImmutable::now('America/Los_Angeles')->startOfDay();

            $range = CalendarRangeCalculator::forView($view, $anchor);
            $query->between($range['rangeStart'], $range['rangeEnd']);

            $calendar = [
                'anchorDate' => $anchor->toDateString(),
                'gridStart' => $range['gridStart']->toDateString(),
                'gridEnd' => $range['gridEnd']->toDateString(),
                'prevDate' => $range['prevDate'],
                'nextDate' => $range['nextDate'],
                'today' => CarbonImmutable::now('America/Los_Angeles')->toDateString(),
            ];
        }

        return Inertia::render('events/index', [
            'events' => PublicEventCard::forEventsPage($query->get()),
            'categories' => Category::orderBy('name')->get(['id', 'name', 'slug']),
            'audiences' => Audience::orderBy('name')->get(['id', 'name', 'slug']),
            'view' => $view,
            'calendar' => $calendar,
        ]);
    }
}
