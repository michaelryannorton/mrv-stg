<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL does not roll back a column added before a later step fails, so a second run must not add it again.
        Schema::hasColumn('community_groups', 'admission') || Schema::table('community_groups', function (Blueprint $table) {
            // How a person comes in: by invitation, or by joining on their own (only for a Public group). Every group that
            // exists now stays by invitation until someone changes it.
            $table->string('admission', 12)->default('invitation')->after('visibility');
        });

        // The permission an administrator gives a leader now covers who can join as well as who can see the group.
        // Renamed in place, so anyone who holds it keeps it. Nothing happens when the permission was never made.
        if (Schema::hasTable('permissions')) {
            // Checked first and separately: MySQL refuses an update that reads the table it updates.
            if (! DB::table('permissions')->where('name', 'groups.set-access')->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->where('name', 'groups.set-visibility')->where('guard_name', 'web')->update(['name' => 'groups.set-access']);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            if (! DB::table('permissions')->where('name', 'groups.set-visibility')->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->where('name', 'groups.set-access')->where('guard_name', 'web')->update(['name' => 'groups.set-visibility']);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('admission');
        });
    }
};
