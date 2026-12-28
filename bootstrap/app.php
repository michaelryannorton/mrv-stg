<?php

use App\Http\Controllers\StatusHealthController;
use App\Http\Middleware\EnsureCollectionAccess;
use App\Http\Middleware\EnsureHolidayLightsOn;
use App\Http\Middleware\EnsureSafetyAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\InviteOnlyGate;
use App\Http\Middleware\RefuseSuspended;
use App\Http\Middleware\RequireSecondStep;
use App\Http\Middleware\ResolveMadePage;
use App\Support\CloudflareProxies;
use App\Support\Content\PageAddress;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The status dashboard's health endpoint. Registered here, outside the `web` group, so polling starts no session,
        // sets no cookie and never meets InviteOnlyGate (which is appended to that group). The token is its protection.
        then: function () {
            Route::get('/_status/health', StatusHealthController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind Cloudflare (production), take the visitor's address and scheme from Cloudflare's headers, so rate limits
        // count each visitor separately. Only Cloudflare's own ranges are trusted; see App\Support\CloudflareProxies.
        $middleware->trustProxies(
            at: CloudflareProxies::RANGES,
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->web(append: [
            InviteOnlyGate::class,
            RefuseSuspended::class,
            RequireSecondStep::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'collection' => EnsureCollectionAccess::class,
            'safety' => EnsureSafetyAccess::class,
        ]);

        // The invite-only gate must see a signed-out visitor before the auth middleware (which would
        // redirect without the noindex header) and before route-model binding (which would answer an
        // unknown channel with a 404). Run it right after the session has started.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: InviteOnlyGate::class);

        // The fallback route's lookup of a made page answers an unknown address before a session is started.
        $middleware->prependToPriorityList(before: StartSession::class, prepend: ResolveMadePage::class);
        // The hidden Holiday Lights pages and staff screens answer 404 at that same point, before the session and the invite-only gate,
        // so a visitor cannot tell their addresses from unknown ones (routes/web.php).
        $middleware->prependToPriorityList(before: StartSession::class, prepend: EnsureHolidayLightsOn::class);

        // Decide authorization before route-model binding, so a user without access gets a 403 for
        // every event id and cannot tell which ids exist from 404-versus-403.
        foreach ([RoleMiddleware::class, PermissionMiddleware::class, RoleOrPermissionMiddleware::class, EnsureCollectionAccess::class] as $authorizer) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $authorizer);
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The fallback route answers GET, so Laravel would call a POST to an address with no route (such as /register)
        // "method not allowed". Only an address some route answers keeps the 405; anything else, a hidden address included, is the 404 it was.
        $exceptions->map(fn (MethodNotAllowedHttpException $e) => PageAddress::answeredByCode(request()->path()) && ! EnsureHolidayLightsOn::hides(request()) ? $e : new NotFoundHttpException);

        // A refused, missing, expired or throttled page is shown in the site's own look, with its header and a way back. Not for
        // a 500 or 503: the page reads the database, which may be what failed. While the site is private, a signed-out visitor
        // is given the plain page, so the site's menu is not shown to someone the gate has not let in.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            if (! in_array($status, [403, 404, 419, 429], true) || $request->expectsJson() || $request->user() === null && config('app.invite_only')) {
                return $response;
            }

            // An address that matches no route, or one refused before the Inertia middleware ran, has not had the shared props
            // (the signed-in account, the menu) added yet; the layout needs them.
            if (Inertia::getShared('auth') === null) {
                // No session was started (an unknown address is answered before one is), so the page is shown to a signed-out visitor.
                if (! $request->hasSession()) {
                    $request->setLaravelSession(app('session')->driver());
                }
                Inertia::share(app(HandleInertiaRequests::class)->share($request));
            }

            return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status)->prepare($request);
        });
    })->create();
