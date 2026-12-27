<?php

namespace App\Support\Groups;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * What an account that came in through a group can reach while the site is private.
 *
 * An account with none of the staff roles is limited, so an account with no role at all is limited
 * too. A limited account reaches the Groups section, the sign-in pages and its own settings.
 * Everything else is refused: a new page is closed to these accounts until it is added here.
 */
class MemberAccess
{
    /** Roles that see the whole private site. */
    public const STAFF_ROLES = ['administrator', 'editor', 'curator', 'organization_manager', 'market_manager', 'artist', 'collection_editor'];

    /** Route names a limited account can reach. A trailing * matches the rest of the name. */
    private const OPEN_ROUTES = [
        'groups.*',
        // The held posts, the history and the settings: open to the route, then closed to anyone without the permission
        // (moderation.review or moderation.configure), by the middleware of those routes. A group's moderator may be given it.
        'admin.safety.*',
        'login',
        'logout',
        'two-step.*',
        'password.*',
        'invitation.*',
        'verification.*',
        'profile.*',
        'appearance',
    ];

    /** Addresses whose route has no name: the sign-in and password-confirmation POSTs, and /settings. */
    private const OPEN_PATHS = ['login', 'confirm-password', 'settings', 'up'];

    public static function isLimited(User $user): bool
    {
        return ! $user->hasAnyRole(self::STAFF_ROLES);
    }

    public static function mayReach(Request $request): bool
    {
        return $request->routeIs(self::OPEN_ROUTES) || $request->is(self::OPEN_PATHS);
    }

    /** May this account open the Groups section at all? Off, it is the administrator's alone. */
    public static function maySeeGroups(User $user): bool
    {
        return config('groups.enabled') || $user->hasRole('administrator');
    }
}
