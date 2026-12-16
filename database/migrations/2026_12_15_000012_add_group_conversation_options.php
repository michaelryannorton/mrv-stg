<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            // One tag to a line. When a tag is required, a new topic of the group must carry one of them.
            $table->text('topic_tags')->nullable();
            $table->boolean('require_topic_tag')->default(false);
            // How many days before a member joined they can read of the group's conversations; null for all of it.
            $table->unsignedSmallInteger('history_days')->nullable();
            // Off by default. Moderators can always see who wrote.
            $table->boolean('anonymous_posting')->default(false);
            // Who may write to everyone in a conversation: off, owners and co-organizers, or all leaders.
            $table->string('everyone_mention', 10)->default('off');
            $table->timestamp('everyone_mentioned_at')->nullable();
        });
        Schema::table('group_topics', function (Blueprint $table) {
            $table->string('tag', 30)->nullable();
            $table->boolean('anonymous')->default(false);
            // Set when an old event's conversation is closed by the site; a leader who reopens it is not overruled.
            $table->timestamp('archived_at')->nullable();
        });
        Schema::table('group_replies', fn (Blueprint $table) => $table->boolean('anonymous')->default(false));
        Schema::table('group_messages', function (Blueprint $table) {
            $table->timestamp('pinned_at')->nullable();
            // Who an event's message goes to: those coming, or those who came.
            $table->string('audience', 10)->default('coming');
        });
        Schema::table('event_settings', fn (Blueprint $table) => $table->timestamp('pinned_at')->nullable());

        // A topic a leader wrote ahead of time, to be posted once or again and again.
        Schema::create('group_topic_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->string('tag', 30)->nullable();
            $table->string('frequency', 12);
            $table->timestamp('next_at');
            $table->date('ends_on')->nullable();
            $table->timestamp('last_posted_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['active', 'next_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_topic_schedules');
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn('pinned_at'));
        Schema::table('group_messages', fn (Blueprint $table) => $table->dropColumn(['pinned_at', 'audience']));
        Schema::table('group_replies', fn (Blueprint $table) => $table->dropColumn('anonymous'));
        Schema::table('group_topics', fn (Blueprint $table) => $table->dropColumn(['tag', 'anonymous', 'archived_at']));
        Schema::table('community_groups', fn (Blueprint $table) => $table->dropColumn(['topic_tags', 'require_topic_tag', 'history_days', 'anonymous_posting', 'everyone_mention', 'everyone_mentioned_at']));
    }
};
