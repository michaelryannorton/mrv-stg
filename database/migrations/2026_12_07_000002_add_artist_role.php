<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The art permissions and the artist role. `art.manage` (administrators and editors) edits the whole art section;
 * `artist-page.edit` (artists) edits the one artist page tied to the account. The administrator holds both.
 * Written against the tables, like the first roles migration; safe to run twice.
 */
return new class extends Migration
{
    private const GRANTS = [
        'art.manage' => ['administrator', 'editor'],
        'artist-page.edit' => ['administrator', 'artist'],
    ];

    public function up(): void
    {
        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'artist', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['name' => $permission, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where(['name' => $permission, 'guard_name' => 'web'])->value('id');

            foreach (DB::table('roles')->where('guard_name', 'web')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->where(['name' => 'artist', 'guard_name' => 'web'])->delete();
        DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_keys(self::GRANTS))->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
