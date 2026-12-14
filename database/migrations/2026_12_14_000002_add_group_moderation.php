<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            // off, new (a member's first posts) or all.
            $table->string('post_approval', 10)->default('off');
            // One word or phrase on a line; a post with one of them waits for approval.
            $table->text('held_words')->nullable();
            $table->unsignedSmallInteger('slow_mode_minutes')->default(0);
            // Who may start a topic about an event: members, or hosts (and leaders).
            $table->string('event_topics', 10)->default('members');
            $table->timestamp('joins_paused_at')->nullable();
            $table->timestamp('posting_paused_at')->nullable();
        });

        Schema::table('group_memberships', function (Blueprint $table) {
            $table->timestamp('posting_paused_until')->nullable();
        });

        foreach (['group_topics', 'group_replies'] as $posts) {
            Schema::table($posts, function (Blueprint $table) {
                // Waiting for a leader: shown to its author and to moderators only.
                $table->timestamp('held_at')->nullable();
                $table->string('held_reason', 20)->nullable();
            });
        }

        Schema::table('moderation_log', function (Blueprint $table) {
            $table->foreignId('group_topic_id')->nullable()->constrained('group_topics')->nullOnDelete();
            $table->foreignId('group_reply_id')->nullable()->constrained('group_replies')->nullOnDelete();
        });

        // One appeal for each decision about a person.
        Schema::create('group_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('moderation_log_id')->unique()->constrained('moderation_log')->cascadeOnDelete();
            $table->text('body');
            $table->string('status', 12)->default('open');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_appeals');
        Schema::table('moderation_log', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_topic_id');
            $table->dropConstrainedForeignId('group_reply_id');
        });
        foreach (['group_topics', 'group_replies'] as $posts) {
            Schema::table($posts, function (Blueprint $table) {
                $table->dropColumn(['held_at', 'held_reason']);
            });
        }
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn('posting_paused_until');
        });
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn(['post_approval', 'held_words', 'slow_mode_minutes', 'event_topics', 'joins_paused_at', 'posting_paused_at']);
        });
    }
};
