<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->boolean('new_event_email')->default(true)->after('announcement_email');
            $table->boolean('reply_email')->default(true)->after('new_event_email');
        });
        // Someone who asked for nothing about events is not started on a new kind of email about them.
        DB::table('group_memberships')->where('event_email', 'none')->update(['new_event_email' => false]);

        Schema::table('group_notices', function (Blueprint $table) {
            // The conversation a reply email is about.
            $table->foreignId('group_topic_id')->nullable()->after('group_message_id')->constrained('group_topics')->cascadeOnDelete();
        });

        // When a person last opened a conversation, so that what has been written since can be marked.
        Schema::create('group_topic_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('group_topic_id')->constrained('group_topics')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['user_id', 'group_topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_topic_reads');
        Schema::table('group_notices', fn (Blueprint $table) => $table->dropConstrainedForeignId('group_topic_id'));
        Schema::table('group_memberships', fn (Blueprint $table) => $table->dropColumn(['new_event_email', 'reply_email']));
    }
};
