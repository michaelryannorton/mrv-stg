<?php

namespace App\Support\Account;

use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChangeRequested;
use App\Notifications\EmailInUse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * A new email address takes effect only after the person, signed in, opens the link sent to it. Until then they sign
 * in with the old one, which is told of the request. An address that another account uses gets a note instead of a
 * link, and the person asking sees the same thing either way, so the form does not show who has an account.
 */
class EmailChange
{
    public const HOURS = 24;

    public function request(User $user, string $email): void
    {
        $user->forceFill(['pending_email' => $email])->save();

        $new = Notification::route('mail', $email);
        User::where('email', $email)->exists()
            ? $new->notify(new EmailInUse)
            : $new->notify(new ConfirmNewEmail($this->link($user)));
        $user->notify(new EmailChangeRequested($email));
    }

    public function link(User $user): string
    {
        return URL::temporarySignedRoute('profile.email.confirm', now()->addHours(self::HOURS), [
            'user' => $user->id,
            'hash' => sha1((string) $user->pending_email),
        ]);
    }

    /** False when the link is for an earlier request, or the address has been taken since. */
    public function confirm(User $user, string $hash): bool
    {
        $email = (string) $user->pending_email;
        if ($email === '' || ! hash_equals(sha1($email), $hash) || User::where('email', $email)->exists()) {
            return false;
        }
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->forceFill(['email' => $email, 'email_verified_at' => now(), 'pending_email' => null])->save();

        return true;
    }
}
