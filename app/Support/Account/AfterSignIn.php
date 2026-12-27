<?php

namespace App\Support\Account;

use App\Models\User;
use App\Support\Groups\MemberAccess;

/** Where a person lands after signing in, when they were not on their way to a page. */
class AfterSignIn
{
    public static function home(User $user): string
    {
        // An account that came in through a group starts in Groups.
        if (MemberAccess::isLimited($user) && ($user->hasRole('resident') || config('app.invite_only'))) {
            return route('groups.index', absolute: false);
        }
        // A person whose only site roles are editor and curator works in the curator workspace; everyone else,
        // including anyone who also holds another role, lands on the dashboard.
        $curatesOnly = $user->can('channels.curate') && $user->roles->pluck('name')->diff(['editor', 'curator'])->isEmpty();

        return route($curatesOnly ? 'curate.index' : 'dashboard', absolute: false);
    }
}
