<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\MarketAssignment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administrator-only: which markets a market manager looks after. Administrator accounts are not managed here (404), and
 * only a person who holds the market manager role can be given a market. Ending an assignment keeps the row, so
 * assigning the same person again reactivates it.
 */
class UserMarketController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        $this->requireManager($user);

        $data = $request->validate(['market_id' => ['required', 'integer', Rule::exists('markets', 'id')]]);
        $market = Market::findOrFail($data['market_id']);

        $assignment = MarketAssignment::firstOrNew(['market_id' => $market->id, 'user_id' => $user->id]);
        if (! $assignment->exists || $assignment->status === 'ended') {
            $assignment->started_at = now();
        }
        $assignment->fill(['status' => 'active', 'ended_at' => null, 'assigned_by_user_id' => $request->user()->id])->save();

        return back()->with('success', "{$user->name} now looks after \"{$market->name}\".");
    }

    public function destroy(User $user, Market $market): RedirectResponse
    {
        $this->requireManager($user);

        $assignment = MarketAssignment::where('user_id', $user->id)->where('market_id', $market->id)->active()->firstOrFail();
        $assignment->update(['status' => 'ended', 'ended_at' => now()]);

        return back()->with('success', "{$user->name} no longer looks after \"{$market->name}\".");
    }

    private function requireManager(User $user): void
    {
        abort_if($user->hasRole('administrator'), 404);
        abort_unless($user->hasRole('market_manager'), 422, 'Only a market manager can be given a market.');
    }
}
