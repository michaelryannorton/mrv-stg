<?php

namespace App\Http\Middleware;

use App\Support\Groups\MemberAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a site private to people who have an account (used on staging, where nothing is ready to be
 * shown). While `app.invite_only` is on, a signed-out visitor is sent to the login page for every
 * address except the ones that sign-in itself needs: login, password reset and the invitation page.
 * Every response that passes through here, including those pages and the redirect, is marked
 * noindex. (An address that matches no route, or no live page made in the editor, is a plain 404 before the session
 * starts: see ResolveMadePage.) With
 * the setting off (the default, and the case locally, in tests and in any production deploy) this
 * does nothing.
 *
 * To open another page to signed-out visitors later (the real front page, for instance), add its
 * route name to OPEN_ROUTES.
 *
 * An account that came in through a group is not let through to the whole site: MemberAccess lists
 * what it can reach, and it is sent to the Groups home from anywhere else.
 */
class InviteOnlyGate
{
    /** Route names a signed-out visitor may reach while the gate is on. */
    private const OPEN_ROUTES = [
        'login',
        // Signing in with an emailed link, and the link in the email with a sign-in code.
        'login.link.*',
        'two-step.link',
        'password.request',
        'password.email',
        'password.reset',
        'password.store',
        'invitation.show',
        'invitation.store',
        // Joining a group: a person who has been invited has no account yet.
        'groups.join.*',
        // The signed link in an email, for choosing what a group sends.
        'groups.unsubscribe.*',
        // The signed link a calendar app subscribes to.
        'groups.calendar.feed',
        // The links in a "confirm your details" email, and the one-time sign-in link after it.
        'details.*',
    ];

    /** Addresses a person is brought back to after signing in: those that arrive by email or in a calendar. */
    private const RETURN_ROUTES = ['profile.email.confirm', 'groups.show', 'groups.events.show', 'groups.events.join'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.invite_only')) {
            return $next($request);
        }

        $response = match (true) {
            // A person following one of these comes back to it after signing in.
            ! $this->mayPass($request) => $request->routeIs(self::RETURN_ROUTES)
                ? redirect()->guest(route('login'))
                : redirect()->route('login'),
            $this->outsideMemberAccess($request) => $this->sendToGroups($request),
            default => $next($request),
        };
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function outsideMemberAccess(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && MemberAccess::isLimited($user) && ! MemberAccess::mayReach($request);
    }

    /** A page request goes to the Groups home; anything that would change or send data is refused. */
    private function sendToGroups(Request $request): Response
    {
        abort_unless($request->isMethodSafe(), 403);

        return redirect()->route('groups.index');
    }

    private function mayPass(Request $request): bool
    {
        if ($request->user() !== null) {
            return true;
        }

        // The login form's POST is the one open route without a name; /up is the framework health check.
        return $request->routeIs(self::OPEN_ROUTES)
            || ($request->isMethod('POST') && $request->is('login'))
            || $request->is('up');
    }
}
