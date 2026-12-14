<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Groups (phase 1): what leaders can set and hand over, reports, blocks, and a record of who did what.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->boolean('moderators_can_remove')->default(false);
            $table->foreignId('ownership_offered_to')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_type', 10);
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 20);
            $table->text('description')->nullable();
            $table->boolean('wants_contact')->default(false);
            // What was reported, as it was then, so a later edit or deletion does not remove the record.
            $table->json('snapshot');
            $table->boolean('urgent')->default(false);
            $table->boolean('admin_only')->default(false);
            $table->string('status', 20)->default('open');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'urgent']);
        });

        Schema::create('moderation_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['blocker_id', 'blocked_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('moderation_log');
        Schema::dropIfExists('reports');
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ownership_offered_to');
            $table->dropColumn('moderators_can_remove');
        });
    }
};
