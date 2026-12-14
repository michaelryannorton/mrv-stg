<?php

namespace App\Support\Account;

use App\Models\GroupInvitation;
use App\Models\GroupSignup;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Groups\EventResponses;
use App\Support\Groups\Photos;
use Illuminate\Support\Facades\DB;

/**
 * Removes an account. Its profile, memberships, blocks and terms records go with the row; reports keep their saved
 * copy with no account attached. Things filed under the email address are deleted here.
 */
class AccountRemoval
{
    public function __construct(private ProfilePictures $pictures) {}

    public function remove(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->profile) {
                $this->pictures->remove($user->profile);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            GroupSignup::where('email', $user->email)->delete();
            GroupInvitation::where('email', $user->email)->delete();
            // Before the row goes, so that the places they held pass to the people waiting.
            EventResponses::withdraw($user->id);
            Conversations::forget($user->id);
            Photos::forget($user->id);
            $user->delete();
        });
    }
}
