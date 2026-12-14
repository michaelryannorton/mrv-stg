<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A conversation in a group, or about one of its events: a topic, and the replies to it.
        Schema::create('group_topics', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            // Empty once its author's account is gone and others had replied.
            $table->text('body')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('last_post_at')->nullable();
            $table->timestamps();
            $table->index(['community_group_id', 'event_id', 'removed_at', 'last_post_at'], 'group_topics_list_index');
        });

        Schema::create('group_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_topic_id')->constrained('group_topics')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['group_topic_id', 'removed_at', 'id']);
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('group_topic_id')->nullable()->constrained('group_topics')->nullOnDelete();
            $table->foreignId('group_reply_id')->nullable()->constrained('group_replies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_topic_id');
            $table->dropConstrainedForeignId('group_reply_id');
        });
        Schema::dropIfExists('group_replies');
        Schema::dropIfExists('group_topics');
    }
};
