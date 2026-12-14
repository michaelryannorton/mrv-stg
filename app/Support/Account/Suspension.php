<?php

namespace App\Support\Account;

use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stops an account from being used without deleting anything of it. RefuseSuspended and the sign-in form keep the
 * person out; the places that act for them without a sign-in (their calendar feed, their email, their invitations,
 * their name on public pages) each ask `User::isSuspended()`.
 */
class Suspension
{
    /** Administrator accounts are not managed on the site, and a pending invitation is revoked instead. */
    public static function allows(User $user): bool
    {
        return ! $user->hasRole('administrator') && ! $user->isPending();
    }

    public static function suspend(User $user, User $by, ?string $reason = null, ?int $reportId = null): void
    {
        DB::transaction(function () use ($user, $by, $reason, $reportId) {
            $user->forceFill([
                'suspended_at' => now(),
                'suspended_by' => $by->id,
                'suspended_reason' => $reason,
                // Ends "remember me" on every device.
                'remember_token' => Str::random(60),
            ])->save();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            // What they wrote to their groups and had not yet gone out does not go.
            GroupNotice::whereIn('group_message_id', GroupMessage::where('author_id', $user->id)->select('id'))
                ->whereNull('outcome')->update(['outcome' => 'skipped', 'done_at' => now()]);
            ModerationLog::record('account_suspended', null, $by, $user->id, $reason, $reportId);
        });
    }

    public static function lift(User $user, User $by): void
    {
        $user->forceFill(['suspended_at' => null, 'suspended_by' => null, 'suspended_reason' => null])->save();
        ModerationLog::record('account_restored', null, $by, $user->id);
    }
}
