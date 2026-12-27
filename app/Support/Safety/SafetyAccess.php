<?php

namespace App\Support\Safety;

use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Who may work the held items and the safety settings: the site's administrators, and anyone given the permission
 * (moderation.review for the queue and the history, moderation.configure for the settings). A permission can be given
 * to a person from the Users screen, or to a whole role.
 */
class SafetyAccess
{
    public const REVIEW = 'moderation.review';

    public const CONFIGURE = 'moderation.configure';

    public static function review(?User $user): bool
    {
        return $user !== null && ($user->hasRole('administrator') || self::holds($user, self::REVIEW));
    }

    public static function configure(?User $user): bool
    {
        return $user !== null && ($user->hasRole('administrator') || self::holds($user, self::CONFIGURE));
    }

    /** Whether the person holds the permission, by a role or directly; false where the permission does not exist yet. */
    public static function holds(User $user, string $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
