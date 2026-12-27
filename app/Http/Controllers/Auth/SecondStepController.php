<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Account\SecondStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SecondStepController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! SecondStep::requiredFor($user) || SecondStep::passed($request, $user)) {
            return redirect()->intended(route('dashboard', absolute: false));
        }
        $sent = SecondStep::waiting($request, $user) || SecondStep::send($request, $user);

        return Inertia::render('auth/two-step', [
            'email' => SecondStep::masked($user->email),
            'sent' => $sent,
            'days' => config('auth.second_step.remember_days'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // The link in the email may have been used in another tab.
        if (SecondStep::passed($request, $request->user())) {
            return redirect()->intended(route('dashboard', absolute: false));
        }
        $data = $request->validate(['code' => 'required|string|max:20', 'remember' => 'boolean']);
        if (! SecondStep::check($request, $request->user(), $data['code'], (bool) ($data['remember'] ?? false))) {
            throw ValidationException::withMessages([
                'code' => SecondStep::waiting($request, $request->user())
                    ? 'That is not the code. Check the latest message and try again.'
                    : 'That code can no longer be used. Send a new one.',
            ]);
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * The link in the email. It finishes the sign-in only in the browser that is waiting for the code: anywhere else it
     * must not, or a person who has someone's password could be let in by that someone opening the email.
     */
    public function link(Request $request, string $token): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user !== null && (SecondStep::passed($request, $user) || SecondStep::checkLink($request, $user, $token))) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        return Inertia::render('auth/two-step-link', ['waiting' => $user !== null]);
    }

    public function resend(Request $request): RedirectResponse
    {
        return SecondStep::send($request, $request->user())
            ? back()->with('status', 'A new code is on its way.')
            : back()->withErrors(['code' => 'The message could not be sent. Try again in a few minutes.']);
    }
}
