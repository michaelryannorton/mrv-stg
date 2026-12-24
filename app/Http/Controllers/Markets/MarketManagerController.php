<?php

namespace App\Http\Controllers\Markets;

use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\User;
use App\Support\Collections\Revisions;
use App\Support\Details\Reminders;
use App\Support\Markets\MarketAttention;
use App\Support\Markets\MarketForm;
use App\Support\Markets\MarketSaver;
use App\Support\Markets\MarketSeasons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A market's manager: the markets they are assigned to and nothing else. Any other market is a 404. They change what a
 * visitor reads on the market's card; internal notes, the verification flag and the research sources
 * stay with editors (MarketSaver::EDITORS_ONLY). A save to a Public market keeps it Public and writes a history line, which shows an administrator "Changed since made Public".
 */
class MarketManagerController extends Controller
{
    public function index(Request $request): RedirectResponse|Response
    {
        $markets = $request->user()->managedMarkets()->orderBy('markets.city')->orderBy('markets.name')->get();

        if ($markets->count() === 1) {
            return redirect()->route('my-markets.edit', $markets->first());
        }

        $today = MarketSeasons::today();
        $stale = MarketAttention::staleBefore($today);

        return Inertia::render('markets-manager/index', [
            'markets' => $markets->map(fn (Market $market) => MarketAttention::row($market, $today, $stale))->values(),
        ]);
    }

    public function edit(Request $request, Market $market): Response
    {
        $this->mine($request, $market);
        $editor = $market->updated_by ? User::find($market->updated_by)?->name : null;

        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            // Internal notes and the research sources are the editors'; they are not sent.
            'values' => [...MarketForm::values($market), 'internal_notes' => ''],
            'market' => [
                'id' => $market->id,
                'name' => $market->name,
                'builtLine' => MarketSeasons::line($market->seasons),
                'seasonNote' => MarketSeasons::note($market->seasons, $market->closed_dates ?? [], MarketSeasons::today()),
                'warnings' => MarketSeasons::warnings($market->seasons),
                'sources' => [],
                'saved' => $editor ? "Last saved {$market->updated_at->timezone(MarketSeasons::TIMEZONE)->format('M j, Y')} by {$editor}." : null,
            ],
            'manager' => [
                'listUrl' => route('my-markets.index', absolute: false),
                'updateUrl' => route('my-markets.update', $market, absolute: false),
                'checkedUrl' => route('my-markets.checked', $market, absolute: false),
                'checkedOn' => $market->checked_on?->format('M j, Y'),
                // The details have not been checked for the staleness period: the screen asks, near the top, whether they are current.
                'due' => $market->checked_on === null || $market->checked_on->toDateString() < MarketAttention::staleBefore(MarketSeasons::today()),
                'hidden' => $market->is_hidden,
                'flagged' => $market->needs_check,
            ],
        ]);
    }

    public function update(Request $request, Market $market, MarketSaver $saver): RedirectResponse
    {
        $this->mine($request, $market);
        [$market, $problem] = $saver->save($request, $market, manager: true);

        $done = redirect()->route('my-markets.edit', $market);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $market->is_hidden ? 'Saved. This market is not on the page yet.' : 'Saved. Visitors see it now.');
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Market $market): RedirectResponse
    {
        $this->mine($request, $market);
        // A manager holds no collection access, so this is a plain save with a history line rather than a review action.
        Revisions::save($market, ['checked_on' => MarketSeasons::today(), 'checked_by' => $request->user()->id, 'updated_by' => $request->user()->id], $request->user(), 'checked');
        Reminders::answered('market', $market, $request->user());

        return back()->with('success', "Thanks for confirming! Information about {$market->name} has been marked current.");
    }

    /** The market must be one this person is assigned to; an administrator or editor uses the editors' screens. */
    private function mine(Request $request, Market $market): void
    {
        abort_unless($request->user()->managedMarkets()->whereKey($market->id)->exists(), 404);
    }
}
