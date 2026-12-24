<?php

namespace App\Support\Collections;

use App\Models\ModerationLog;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Giving a person access to one collection at a time. Each collection is one permission (`collection.<key>.edit`); holding any of them
 * means holding the `collection_editor` role, which counts as staff so the person is not treated as a limited account. Each grant and
 * each withdrawal is written to the moderation log.
 */
final class CollectionGrants
{
    /** @return list<string> the keys of the collections this person holds directly */
    public static function granted(User $user): array
    {
        $names = $user->permissions()->pluck('name')->all();

        return array_values(array_filter(Collections::keys(), fn (string $key) => in_array("collection.{$key}.edit", $names, true)));
    }

    /**
     * Make the person's direct collection access exactly `$keys`.
     *
     * @param  list<string>  $keys
     */
    public static function sync(User $user, array $keys, ?User $by): void
    {
        $keys = array_values(array_intersect(Collections::keys(), $keys));
        $held = self::granted($user);
        foreach (Collections::keys() as $key) {
            $name = "collection.{$key}.edit";
            if (in_array($key, $keys, true) && ! in_array($key, $held, true)) {
                $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
                ModerationLog::record('permission_granted', null, $by, $user->id, $name);
            } elseif (! in_array($key, $keys, true) && in_array($key, $held, true)) {
                $user->revokePermissionTo($name);
                ModerationLog::record('permission_revoked', null, $by, $user->id, $name);
            }
        }
        self::alignRole($user);
    }

    /** The role follows the permissions: held with any collection, dropped with none. */
    public static function alignRole(User $user): void
    {
        $holds = self::granted($user) !== [];
        $has = $user->hasRole(CollectionAccess::COLLECTION_ROLE);
        if ($holds && ! $has) {
            $user->assignRole(Role::findOrCreate(CollectionAccess::COLLECTION_ROLE, 'web'));
        } elseif (! $holds && $has) {
            $user->removeRole(CollectionAccess::COLLECTION_ROLE);
        }
    }

    /** @return array<string, string> key => label, for the ticks on a person's screen and the invitation form */
    public static function options(): array
    {
        return array_map(fn (Collection $c) => $c->label, Collections::all());
    }
}
