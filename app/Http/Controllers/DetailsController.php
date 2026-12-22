<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Details\Kinds;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * The link in a "confirm your details" email (decisions/2026-12-21-details-reminder-email.md). It is signed for one
 * person and one record. Opening it signs that person in and goes to the screen where they look after the record; it
 * changes nothing else. A mail program that opens the link first gets its own session and nothing more.
 */
class DetailsController extends Controller
{
    public function open(Request $request, string $kind, int $subject, User $user): BaseResponse
    {
        // A mail program or browser fetching the link ahead of time does nothing.
        if ($this->prefetching($request)) {
            return new Response('', 204);
        }

        $handler = Kinds::get($kind);
        $record = $handler?->find($subject);
        // The same answer whether the record is gone or the person no longer looks after it.
        abort_if($handler === null || $record === null || $user->isSuspended() || ! $handler->manages($user, $record), 404);

        if (Auth::id() !== $user->id) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        // The second sign-in step, where the person needs one, comes next and returns to this screen afterwards.
        return redirect($handler->editPath($record));
    }

    /** Does the request say it is a prefetch or a preview rather than a person opening the link? */
    private function prefetching(Request $request): bool
    {
        $says = strtolower(implode(' ', array_filter([$request->header('Sec-Purpose'), $request->header('Purpose'), $request->header('X-Moz')])));

        return str_contains($says, 'prefetch') || str_contains($says, 'preview');
    }
}
