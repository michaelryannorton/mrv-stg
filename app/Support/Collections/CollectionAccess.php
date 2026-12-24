<?php

namespace App\Support\Collections;

use App\Models\User;

/**
 * The one place that answers "may this person do this in this collection". Administrators may do everything. The Editor role may edit every
 * collection but not publish. Anyone else holds the collection's own permissions (the Collection access panel on a person's screen).
 */
final class CollectionAccess
{
    public const ADMIN_ROLE = 'administrator';

    public const COLLECTION_ROLE = 'collection_editor';

    public static function canEdit(?User $user, string $key): bool
    {
        return self::has($user, "collection.{$key}.edit");
    }

    public static function canPublish(?User $user, string $key): bool
    {
        return self::has($user, "collection.{$key}.publish");
    }

    /** Private notes and history are read by the same people who may edit. */
    public static function canReadNotes(?User $user, string $key): bool
    {
        return self::canEdit($user, $key);
    }

    public static function canExport(?User $user): bool
    {
        return self::has($user, 'data.export');
    }

    public static function isAdministrator(?User $user): bool
    {
        return $user !== null && $user->hasRole(self::ADMIN_ROLE);
    }

    /** The collections this person may edit. @return list<string> */
    public static function editable(?User $user): array
    {
        return array_values(array_filter(Collections::keys(), fn (string $key) => self::canEdit($user, $key)));
    }

    /** @return list<string> */
    public static function publishable(?User $user): array
    {
        return array_values(array_filter(Collections::keys(), fn (string $key) => self::canPublish($user, $key)));
    }

    /**
     * Who can read the private notes of a collection, for the line under the notes box: the number of people and what they are.
     *
     * @return array{count: int, text: string, names: list<string>}
     */
    public static function notesAudience(string $key): array
    {
        $label = Collections::get($key)->label;
        $people = User::query()
            ->where(fn ($q) => $q->role(self::ADMIN_ROLE)->orWhere(fn ($w) => $w->permission("collection.{$key}.edit")))
            ->orderBy('name')->get(['id', 'name']);
        $count = $people->count();

        return [
            'count' => $count,
            'text' => "Private. Visible to administrators and to editors of {$label} ({$count} ".($count === 1 ? 'person' : 'people').'). Never shown to visitors.',
            'names' => $people->pluck('name')->all(),
        ];
    }

    /**
     * Who can read the private notes of an artist or a show: administrators and people who manage art.
     *
     * @return array{count: int, text: string, names: list<string>}
     */
    public static function artNotesAudience(): array
    {
        $people = User::query()
            ->where(fn ($q) => $q->role(self::ADMIN_ROLE)->orWhere(fn ($w) => $w->permission('art.manage')))
            ->orderBy('name')->get(['id', 'name']);
        $count = $people->count();

        return [
            'count' => $count,
            'text' => "Private. Visible to administrators and to people who manage art ({$count} ".($count === 1 ? 'person' : 'people').'). Never shown to visitors or to the artist.',
            'names' => $people->pluck('name')->all(),
        ];
    }

    private static function has(?User $user, string $permission): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->hasRole(self::ADMIN_ROLE) || $user->hasPermissionTo($permission);
    }
}
