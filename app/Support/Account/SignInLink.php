<?php

namespace App\Support\Account;

use App\Models\User;
use App\Notifications\SignInLinkMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Signing in with an emailed link in place of a password.
 *
 * Only a fingerprint of the token is kept, in the cache, until it is used or runs out. A link stops working when the
 * account's address or password changes. It shows that the person reads the account's mailbox, which is what the emailed
 * code shows too, so a person who signs in this way is not asked for a code as well.
 */
class SignInLink
{
    /**
     * Sends a link if the address has an account that can sign in. The caller says the same thing either way.
     *
     * @param  string|null  $next  the page the person was going to
     */
    public static function send(string $email, bool $remember, ?string $next = null): void
    {
        $user = User::where('email', Str::lower(trim($email)))->first();
        if ($user === null || $user->isSuspended() || $user->isPending()) {
            return;
        }
        $token = Str::random(48);
        Cache::put(self::key($token), [
            'user' => $user->id, 'stamp' => self::stamp($user), 'remember' => $remember, 'next' => $next,
        ], now()->addMinutes(self::minutes()));
        try {
            $user->notify(new SignInLinkMail(route('login.link.show', $token)));
        } catch (\Throwable $e) {
            Cache::forget(self::key($token));
            report($e);
        }
    }

    /** The person a link is for, without using it up. Nothing for a link that is spent, too old or no longer right. */
    public static function person(string $token): ?User
    {
        return self::read(Cache::get(self::key($token)));
    }

    /**
     * Uses the link up. Two requests at once cannot both use it.
     *
     * @return array{user: User, remember: bool, next: string|null}|null
     */
    public static function use(string $token): ?array
    {
        $kept = Cache::lock(self::key($token).':use', 10)->get(fn () => Cache::pull(self::key($token)));
        $user = self::read($kept ?: null);

        return $user === null ? null : ['user' => $user, 'remember' => $kept['remember'], 'next' => $kept['next']];
    }

    public static function minutes(): int
    {
        return (int) config('auth.sign_in_link_minutes');
    }

    private static function read(mixed $kept): ?User
    {
        $user = is_array($kept) ? User::find($kept['user']) : null;

        return $user !== null && ! $user->isSuspended() && hash_equals(self::stamp($user), $kept['stamp']) ? $user : null;
    }

    private static function key(string $token): string
    {
        return 'sign-in-link:'.hash('sha256', $token);
    }

    private static function stamp(User $user): string
    {
        return hash_hmac('sha256', $user->email.'|'.$user->getAuthPassword(), (string) config('app.key'));
    }
}
