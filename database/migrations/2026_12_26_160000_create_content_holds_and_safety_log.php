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
        // A topic or reply held by the site (not by a group's leaders): only its author and a reviewer can see it.
        foreach (['group_topics', 'group_replies'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('screened_at')->nullable()->index();
            });
        }

        // The queue of those items, one row for each.
        Schema::create('content_holds', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('group_topic_id')->nullable();
            $table->foreignId('community_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('person_id')->constrained('users')->cascadeOnDelete();
            $table->json('rules');
            $table->text('snapshot');
            $table->string('status', 10)->default('pending');
            // platform: reviewed by the site's reviewers. group: reserved for the day group owners may review.
            $table->string('scope', 10)->default('platform');
            // A reply written to a held topic is released or kept back with the topic, and has no row of its own to review.
            $table->foreignId('parent_hold_id')->nullable()->constrained('content_holds')->cascadeOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['kind', 'item_id']);
            $table->index(['status', 'created_at']);
        });

        // The history of what was done to held items and to the safety settings. Apart from moderation_log, which group
        // leaders can read for their own group.
        Schema::create('safety_log', function (Blueprint $table) {
            $table->id();
            $table->string('action', 40)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('community_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hold_id')->nullable()->constrained('content_holds')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->index();
        });

        $now = now();
        $administrator = DB::table('roles')->where(['name' => 'administrator', 'guard_name' => 'web'])->value('id');
        foreach (['moderation.review', 'moderation.configure'] as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            if ($administrator !== null) {
                $id = DB::table('permissions')->where(['name' => $name, 'guard_name' => 'web'])->value('id');
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $administrator]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_log');
        Schema::dropIfExists('content_holds');
        foreach (['group_topics', 'group_replies'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['screened_at']);
                $t->dropColumn('screened_at');
            });
        }
        DB::table('permissions')->whereIn('name', ['moderation.review', 'moderation.configure'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
