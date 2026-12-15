<?php

namespace App\Http\Controllers\Markets;

use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\User;
use App\Support\Markets\MarketAttention;
use App\Support\Markets\MarketForm;
use App\Support\Markets\MarketSaver;
use App\Support\Markets\MarketSeasons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the farmers market records behind /farmers-markets. Saving goes live at once. */
class MarketController extends Controller
{
    public function index(): Response
    {
        $today = MarketSeasons::today();
        $stale = MarketAttention::staleBefore($today);

        $markets = Market::orderBy('city')->orderBy('name')->get();
        // Which markets were last saved by one of their managers, so an editor can look at what changed.
        $managers = User::role('market_manager')->whereIn('id', $markets->pluck('updated_by')->filter()->unique())->pluck('id');
        $rows = $markets->map(fn (Market $m) => [...MarketAttention::row($m, $today, $stale), 'by_manager' => $managers->contains($m->updated_by)]);

        // Those needing attention first, hidden ones last; city and name order within each group.
        $rows = $rows->sortBy(fn (array $row) => $row['hidden'] ? 2 : ($row['attention'] === [] ? 1 : 0))->values();

        return Inertia::render('markets-admin/index', ['markets' => $rows]);
    }

    public function create(): Response
    {
        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values(null),
            'market' => null,
        ]);
    }

    public function edit(Market $market): Response
    {
        $editor = $market->updated_by ? User::find($market->updated_by)?->name : null;

        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values($market),
            'market' => [
                'id' => $market->id,
                'name' => $market->name,
                'builtLine' => MarketSeasons::line($market->seasons),
                'seasonNote' => MarketSeasons::note($market->seasons, $market->closed_dates ?? [], MarketSeasons::today()),
                'warnings' => MarketSeasons::warnings($market->seasons),
                'sources' => array_map(fn (array $s) => [
                    'name' => (string) ($s['name'] ?? ''),
                    'url' => (string) ($s['url'] ?? ''),
                ], $market->sources ?? []),
                'saved' => $editor ? "Last saved {$market->updated_at->timezone(MarketSeasons::TIMEZONE)->format('M j, Y')} by {$editor}." : null,
            ],
        ]);
    }

    public function store(Request $request, MarketSaver $saver): RedirectResponse
    {
        return $this->saved(...$saver->save($request, new Market(['slug' => ''])));
    }

    public function update(Request $request, Market $market, MarketSaver $saver): RedirectResponse
    {
        return $this->saved(...$saver->save($request, $market));
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Market $market): RedirectResponse
    {
        $market->update(['checked_on' => MarketSeasons::today(), 'updated_by' => $request->user()->id]);

        return back()->with('success', "{$market->name}: marked as checked today.");
    }

    private function saved(Market $market, ?string $problem): RedirectResponse
    {
        $done = redirect()->route('markets.manage.edit', $market);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $market->is_hidden ? 'Saved. This market is hidden from the page.' : 'Saved. It is on the Farmers Markets page now.');
    }
}
