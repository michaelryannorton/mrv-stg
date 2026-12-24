<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * The review workflow of the four research collections (decisions/2026-12-24-review-workflow-collection-access-private-notes-and-admin-only-export.md):
 * a state on every record (in_progress, complete, returned, public, hidden), who a record is assigned to, who checked it, a snapshot of what the
 * last import wrote, a confirmation for Outdoors and Galleries, the edit history, the export log, and the role and permissions for per-collection access.
 *
 * `is_hidden` stays and mirrors "not public" so the public pages keep reading it. Records shown at this migration become public (on staging; production's
 * tables are empty). Safe to run twice.
 */
return new class extends Migration
{
    private const TABLES = ['outings', 'galleries', 'help_resources', 'leader_guides'];

    private const KEYS = ['outdoors', 'galleries', 'find-help', 'lead-a-group'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'review_state')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->string('review_state', 12)->default('in_progress')->after('is_hidden');
                $t->timestamp('published_at')->nullable();
                $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('assigned_at')->nullable();
                $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $t->json('import_snapshot')->nullable();
                // What the research file said about showing the record (null for a record made on the site).
                $t->boolean('research_shown')->nullable();
                $t->index(['review_state', 'assigned_to']);
                if (in_array($table, ['outings', 'galleries'], true)) {
                    $t->date('confirmed_on')->nullable();
                    $t->string('confirmed_method', 20)->default('');
                    $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                }
            });

            // Records shown now become public; the others stay in progress. A record that came from the research file keeps what the file said.
            DB::table($table)->where('is_hidden', false)->update(['review_state' => 'public', 'published_at' => now()]);
            if (Schema::hasColumn($table, 'source_id')) {
                DB::table($table)->where('source_id', 'not like', 'MRV%')->update(['research_shown' => DB::raw('NOT is_hidden')]);
            }
        }

        if (! Schema::hasTable('record_revisions')) {
            Schema::create('record_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('collection', 30);
                $table->unsignedBigInteger('record_id');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                // created, updated, checked, state, assigned, imported, bulk, file_update
                $table->string('action', 20);
                $table->json('changes')->nullable();
                $table->text('note')->nullable();
                $table->string('batch_id', 36)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['collection', 'record_id', 'id']);
                $table->index('batch_id');
            });
        }

        if (! Schema::hasTable('data_export_logs')) {
            Schema::create('data_export_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('collection', 30);
                $table->string('format', 10);
                $table->json('filter')->nullable();
                $table->unsignedInteger('rows');
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at']);
            });
        }

        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'collection_editor', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $roles = DB::table('roles')->where('guard_name', 'web')->whereIn('name', ['administrator', 'editor'])->pluck('id', 'name');

        $permissions = ['data.export' => ['administrator']];
        foreach (self::KEYS as $key) {
            $permissions["collection.$key.edit"] = ['administrator', 'editor'];
            $permissions["collection.$key.publish"] = ['administrator'];
        }
        foreach ($permissions as $name => $holders) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id');
            foreach ($holders as $holder) {
                if (isset($roles[$holder])) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roles[$holder]]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('data_export_logs');
        Schema::dropIfExists('record_revisions');
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex(['review_state', 'assigned_to']);
                foreach (['published_by', 'assigned_to', 'checked_by'] as $fk) {
                    $t->dropConstrainedForeignId($fk);
                }
                if (in_array($table, ['outings', 'galleries'], true)) {
                    $t->dropConstrainedForeignId('confirmed_by');
                    $t->dropColumn(['confirmed_on', 'confirmed_method']);
                }
                $t->dropColumn(['review_state', 'published_at', 'assigned_at', 'import_snapshot', 'research_shown']);
            });
        }
        DB::table('roles')->where(['name' => 'collection_editor', 'guard_name' => 'web'])->delete();
        $names = ['data.export'];
        foreach (self::KEYS as $key) {
            array_push($names, "collection.$key.edit", "collection.$key.publish");
        }
        DB::table('permissions')->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
