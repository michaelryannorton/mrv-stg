<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The resident role: a person who came in through a group. It grants no permission; it marks an
 * account that reaches only the Groups section while the site is private (App\Support\Groups\MemberAccess).
 * "Member" means membership of one group and is not a site role. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'resident', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->where(['name' => 'resident', 'guard_name' => 'web'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
