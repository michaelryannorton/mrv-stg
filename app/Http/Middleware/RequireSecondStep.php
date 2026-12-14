<?php

namespace App\Http\Middleware;

use App\Support\Account\SecondStep;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Holds a person who must pass the second sign-in step at that screen until they have. */
class RequireSecondStep
{
    /** Reachable before it: the step itself, signing out, and the signed links that work without signing in. */
    private const OPEN_ROUTES = ['two-step.*', 'logout', 'groups.unsubscribe.*', 'groups.calendar.feed'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $request->routeIs(self::OPEN_ROUTES) || ! SecondStep::requiredFor($user) || SecondStep::passed($request, $user)) {
            return $next($request);
        }

        // A page asked for is returned to afterwards.
        return $request->isMethod('GET') ? redirect()->guest(route('two-step.show')) : redirect()->route('two-step.show');
    }
}
