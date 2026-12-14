<?php

namespace App\Http\Middleware;

use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Before a person uses Groups they have stated that they are 18 or over and accepted the current terms. A person who
 * joined with an invitation did so then. This catches an account that existed before (a leader appointed by an
 * administrator) and everyone after the terms change. Administrators publish the terms and are not asked.
 */
class RequireGroupTerms
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->hasRole('administrator') || ! MemberAccess::maySeeGroups($user) || Invitations::hasAcceptedTerms($user)) {
            return $next($request);
        }
        if ($request->isMethod('GET')) {
            redirect()->setIntendedUrl($request->fullUrl());
        }

        return redirect()->route('groups.accept');
    }
}
