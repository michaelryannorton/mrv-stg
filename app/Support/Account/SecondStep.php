<?php

namespace App\Support\Account;

use App\Models\GroupMembership;
use App\Models\User;
use App\Notifications\SecondStepCode;
use App\Support\Safety\SafetyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;

/**
 * The second sign-in step: a six-digit code emailed to administrators, editors and curators, and to those who run or moderate a group.
 * A device can be remembered; a change of password ends that.
 */
class SecondStep
{
    public const COOKIE = 'second_step';

    /** Wrong codes allowed before a new one has to be sent. */
    private const TRIES = 5;

    public static function requiredFor(User $user): bool
    {
        if (! config('auth.second_step.enabled')) {
            return false;
        }

        // Those who may read held posts are asked too: they see what members wrote that no one else may see.
        return $user->hasAnyRole(['administrator', 'editor', 'curator']) || SafetyAccess::holds($user, SafetyAccess::REVIEW) || GroupMembership::where('user_id', $user->id)->where('status', 'active')
            ->whereIn('role', ['owner', 'co_organizer', 'moderator'])->exists();
    }

    /** Has this person done it in this session, or on this device lately? */
    public static function passed(Request $request, User $user): bool
    {
        if ($request->session()->get('second_step') === $user->id) {
            return true;
        }
        $kept = json_decode((string) $request->cookie(self::COOKIE), true);
        if (! is_array($kept) || ($kept['user'] ?? null) !== $user->id || ($kept['until'] ?? 0) < now()->getTimestamp()
            || ! hash_equals(self::fingerprint($user), (string) ($kept['key'] ?? ''))) {
            return false;
        }
        $request->session()->put('second_step', $user->id);

        return true;
    }

    /** Is there a code this person could still type? */
    public static function waiting(Request $request, User $user): bool
    {
        $code = $request->session()->get('second_step_code');

        return is_array($code) && $code['user'] === $user->id && $code['until'] >= now()->getTimestamp() && $code['tries'] < self::TRIES;
    }

    /** False when the message could not be sent; the code is then not kept. */
    public static function send(Request $request, User $user): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            $user->notify(new SecondStepCode($code));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
        $request->session()->put('second_step_code', [
            'user' => $user->id,
            'hash' => Hash::make($code),
            'until' => now()->addMinutes(config('auth.second_step.code_minutes'))->getTimestamp(),
            'tries' => 0,
        ]);

        return true;
    }

    public static function check(Request $request, User $user, string $typed, bool $remember): bool
    {
        if (! self::waiting($request, $user)) {
            return false;
        }
        $code = $request->session()->get('second_step_code');
        if (! Hash::check(preg_replace('/\s+/', '', $typed), $code['hash'])) {
            $request->session()->put('second_step_code.tries', $code['tries'] + 1);

            return false;
        }
        $request->session()->forget('second_step_code');
        $request->session()->regenerate();
        $request->session()->put('second_step', $user->id);
        if ($remember) {
            $days = config('auth.second_step.remember_days');
            Cookie::queue(self::COOKIE, json_encode([
                'user' => $user->id,
                'until' => now()->addDays($days)->getTimestamp(),
                'key' => self::fingerprint($user),
            ]), $days * 1440);
        }

        return true;
    }

    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
