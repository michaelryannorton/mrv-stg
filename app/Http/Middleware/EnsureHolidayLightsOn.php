<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Holiday Lights pages and their staff screens answer 404 while `services.holiday_lights.enabled` is false. Runs before
 * the session starts (bootstrap/app.php), as ResolveMadePage does for an unknown address, so the two answers are the same.
 */
class EnsureHolidayLightsOn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('services.holiday_lights.enabled'), 404);

        return $next($request);
    }

    /** True for an address of the section while it is hidden, whatever the method. */
    public static function hides(Request $request): bool
    {
        return ! config('services.holiday_lights.enabled') && $request->is('holiday-lights', 'holiday-lights/*', 'manage/holiday', 'manage/holiday/*');
    }
}
