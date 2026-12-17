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
        Schema::table('community_groups', function (Blueprint $table) {
            // How a person comes in: by invitation, or by joining on their own (only for a Public group). Every group that
            // exists now stays by invitation until someone changes it.
            $table->string('admission', 12)->default('invitation')->after('visibility');
        });

        // The permission an administrator gives a leader now covers who can join as well as who can see the group.
        // Renamed in place, so anyone who holds it keeps it. Nothing happens when the permission was never made.
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('name', 'groups.set-visibility')->where('guard_name', 'web')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('permissions as p2')->where('p2.name', 'groups.set-access')->where('p2.guard_name', 'web'))
                ->update(['name' => 'groups.set-access']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('name', 'groups.set-access')->where('guard_name', 'web')
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('permissions as p2')->where('p2.name', 'groups.set-visibility')->where('p2.guard_name', 'web'))
                ->update(['name' => 'groups.set-visibility']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('admission');
        });
    }
};
