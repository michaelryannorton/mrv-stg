<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Collections\CollectionGrants;
use App\Support\Collections\Collections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Administrator-only: which collections a person may work on, one tick each, on top of their roles. Administrator accounts are not managed
 * here (404). A person with a collection ticked can open that collection's staff screens, read its private notes and mark records
 * Complete; they can never make a record Public or download data.
 */
class UserCollectionAccessController extends Controller
{
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('administrator'), 404);

        $data = $request->validate([
            'collections' => ['nullable', 'array'],
            'collections.*' => ['string', 'distinct', Rule::in(Collections::keys())],
        ]);
        DB::transaction(fn () => CollectionGrants::sync($user, $data['collections'] ?? [], $request->user()));

        return back()->with('success', "Saved the collection access of {$user->name}.");
    }
}
