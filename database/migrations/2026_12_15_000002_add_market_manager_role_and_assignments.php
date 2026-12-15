<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * The market manager role, its permission, and the table that ties a manager to the markets they look after.
 * `market-page.edit` opens the manager's screen; which markets it reaches comes from an active row in
 * `market_assignments`, so a role with no assignment, or an assignment with no role, reaches nothing. Ending an
 * assignment keeps the row. Changes no existing data; safe to run twice.
 */
return new class extends Migration
{
    private const PERMISSION = 'market-page.edit';

    public function up(): void
    {
        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'market_manager', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where(['name' => self::PERMISSION, 'guard_name' => 'web'])->value('id');

        foreach (DB::table('roles')->where('guard_name', 'web')->whereIn('name', ['administrator', 'market_manager'])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        if (! Schema::hasTable('market_assignments')) {
            Schema::create('market_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('market_id')->constrained('markets')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 20)->default('active'); // active, ended
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['market_id', 'user_id']);
                $table->index(['user_id', 'status']);
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('market_assignments');
        DB::table('roles')->where(['name' => 'market_manager', 'guard_name' => 'web'])->delete();
        DB::table('permissions')->where(['name' => self::PERMISSION, 'guard_name' => 'web'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
