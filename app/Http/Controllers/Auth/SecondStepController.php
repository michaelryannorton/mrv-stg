<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Account\SecondStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
            // Enough to know which mailbox to look in.
            'email' => Str::mask($user->email, '•', 2, max(0, strpos($user->email, '@') - 2)),
            'sent' => $sent,
            'days' => config('auth.second_step.remember_days'),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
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

    public function resend(Request $request): RedirectResponse
    {
        return SecondStep::send($request, $request->user())
            ? back()->with('status', 'A new code is on its way.')
            : back()->withErrors(['code' => 'The message could not be sent. Try again in a few minutes.']);
    }
}
