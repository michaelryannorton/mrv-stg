<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Asks a signed-in person to accept the current terms before they use Groups. */
class GroupTermsController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);

        return Invitations::hasAcceptedTerms($request->user())
            ? redirect()->route('groups.index')
            : Inertia::render('groups/accept');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);
        $request->validate(['adult' => 'accepted', 'terms' => 'accepted'], [
            'adult.accepted' => __('groups.refused.adult_to_use'),
            'terms.accepted' => __('groups.refused.terms_to_use'),
        ]);
        Invitations::recordTerms($request->user());

        return redirect()->intended(route('groups.index'));
    }
}
