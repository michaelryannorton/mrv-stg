<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 2 of the review workflow (logs/2026 1224 1226 Plan For Phase 2 Of The Review Workflow, Museums, Farmers Markets And Public Art.md):
 * the same state, assignment, check and snapshot columns as the four research collections, on `listings` (museums), `markets` and `artworks`,
 * and the permissions `collection.museums|markets|public-art.edit|publish`. Artworks also gain `checked_on`, `updated_by` and `internal_notes`,
 * which the other two already have.
 *
 * `is_hidden` stays and mirrors "not public". Records shown at this migration become public, so no public page changes. `is_withheld` on
 * artworks and artists is not touched. Safe to run twice.
 */
return new class extends Migration
{
    private const TABLES = ['listings', 'markets', 'artworks'];

    private const KEYS = ['museums', 'markets', 'public-art'];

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
                $t->boolean('research_shown')->nullable();
                $t->index(['review_state', 'assigned_to']);
                if ($table === 'artworks') {
                    $t->date('checked_on')->nullable();
                    $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                    $t->text('internal_notes')->nullable();
                }
            });

            // Records shown now become public; the others stay in progress.
            // `listings` is shared with any later collection of cards; the review state applies to every row of the table.
            DB::table($table)->where('is_hidden', false)->update(['review_state' => 'public', 'published_at' => now()]);
        }

        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'collection_editor', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $roles = DB::table('roles')->where('guard_name', 'web')->whereIn('name', ['administrator', 'editor'])->pluck('id', 'name');

        $permissions = [];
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
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'review_state')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex(['review_state', 'assigned_to']);
                foreach (['published_by', 'assigned_to', 'checked_by'] as $fk) {
                    $t->dropConstrainedForeignId($fk);
                }
                if ($table === 'artworks') {
                    $t->dropConstrainedForeignId('updated_by');
                    $t->dropColumn(['checked_on', 'internal_notes']);
                }
                $t->dropColumn(['review_state', 'published_at', 'assigned_at', 'import_snapshot', 'research_shown']);
            });
        }
        $names = [];
        foreach (self::KEYS as $key) {
            array_push($names, "collection.$key.edit", "collection.$key.publish");
        }
        DB::table('permissions')->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
