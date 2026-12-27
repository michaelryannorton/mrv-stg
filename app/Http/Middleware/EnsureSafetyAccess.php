<?php

namespace App\Http\Middleware;

use App\Support\Safety\SafetyAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets through an administrator or a holder of the permission: `safety:review` or `safety:configure`. Others see a 404. */
class EnsureSafetyAccess
{
    public function handle(Request $request, Closure $next, string $what): Response
    {
        $allowed = $what === 'configure' ? SafetyAccess::configure($request->user()) : SafetyAccess::review($request->user());
        abort_unless($allowed, 404);

        return $next($request);
    }
}
