<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The Holiday Lights pages and their staff screens answer 404 while `services.holiday_lights.enabled` is false. */
class EnsureHolidayLightsOn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('services.holiday_lights.enabled'), 404);

        return $next($request);
    }
}
