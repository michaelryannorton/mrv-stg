<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Account\AfterSignIn;
use App\Support\Account\SecondStep;
use App\Support\Account\SignInLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/** Signing in with an emailed link. */
class SignInLinkController extends Controller
{
    /** The answer is the same whether or not the address has an account, and so is the time it takes. */
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|string|email|max:255', 'remember' => 'boolean']);

        $limit = 'sign-in-link:'.sha1(Str::lower(trim($data['email'])));
        if (RateLimiter::tooManyAttempts($limit, 3)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($limit) / 60));
            throw ValidationException::withMessages([
                'email' => __('account.sign_in_link_wait', ['time' => $minutes === 1 ? 'a minute' : "{$minutes} minutes"]),
            ]);
        }
        RateLimiter::hit($limit, 900);

        $next = $request->session()->get('url.intended');
        defer(fn () => SignInLink::send($data['email'], (bool) ($data['remember'] ?? false), $next));

        return to_route('login')->with('status', __('account.sign_in_link_sent', ['minutes' => SignInLink::minutes()]));
    }

    /**
     * The page behind the link. It sends the request that signs the person in by itself. Fetching the page does not use
     * the link up, because mail programs fetch links on their own to check them.
     */
    public function show(Request $request, string $token): Response
    {
        $person = SignInLink::person($token);
        $response = $person === null
            ? $this->stale()
            : Inertia::render('auth/sign-in-link', ['token' => $token, 'email' => SecondStep::masked($person->email)])->toResponse($request);
        // The address of this page holds the token.
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function store(Request $request, string $token): Response
    {
        $link = SignInLink::use($token);
        if ($link === null) {
            return $this->stale();
        }
        Auth::guard('web')->login($link['user'], $link['remember']);
        $request->session()->regenerate();
        SecondStep::markPassed($request, $link['user']);

        // A full page load, as after signing in with a password: the page's list of routes is different now.
        return Inertia::location(redirect($link['next'] ?? AfterSignIn::home($link['user'])));
    }

    private function stale(): RedirectResponse
    {
        return to_route('login')->with('status', __('account.sign_in_link_stale'));
    }
}
