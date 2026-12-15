<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Organization managers: the permission that opens their screens, the table that ties a manager to the
 * organizations they look after, and a log of what a manager did to an event. The role `organization_manager`
 * already exists (seeded with no permissions). The permission opens the screens; which events they reach comes
 * from an active row in `organization_assignments`, so a role with no assignment, or an assignment with no role,
 * reaches nothing. Ending an assignment keeps the row. Changes no existing data; safe to run twice.
 */
return new class extends Migration
{
    private const PERMISSION = 'organization-events.edit';

    public function up(): void
    {
        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'organization_manager', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('permissions')->insertOrIgnore(['name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where(['name' => self::PERMISSION, 'guard_name' => 'web'])->value('id');

        foreach (DB::table('roles')->where('guard_name', 'web')->whereIn('name', ['administrator', 'organization_manager'])->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }

        if (! Schema::hasTable('organization_assignments')) {
            Schema::create('organization_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 20)->default('active'); // active, ended
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['organization_id', 'user_id']);
                $table->index(['user_id', 'status']);
            });
        }

        if (! Schema::hasTable('event_edit_log')) {
            Schema::create('event_edit_log', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->string('action', 20); // created, edited, withdrew, put_back, used_feed_value
                $table->json('changed_fields')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['event_id', 'created_at']);
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The role stays: it was there before this migration. */
    public function down(): void
    {
        Schema::dropIfExists('event_edit_log');
        Schema::dropIfExists('organization_assignments');
        DB::table('permissions')->where(['name' => self::PERMISSION, 'guard_name' => 'web'])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
