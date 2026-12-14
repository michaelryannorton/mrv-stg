<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a group's leaders write: to the members (no event), or about one event to the people who answered.
        Schema::create('group_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 150);
            $table->text('body');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['community_group_id', 'event_id', 'created_at']);
        });

        // Email waiting to be sent or dealt with. What it says is written when it goes, from the event or message as it
        // then is, and whether the person still wants it is asked then too.
        Schema::create('group_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('group_message_id')->nullable()->constrained('group_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16);
            // The start time a reminder was about: a moved event is reminded again.
            $table->timestamp('about_start')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            // After a failed send, not before this.
            $table->timestamp('retry_at')->nullable();
            // Null while waiting; then sent, skipped or failed.
            $table->string('outcome', 16)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['outcome', 'id']);
            $table->index(['event_id', 'user_id', 'kind']);
        });

        Schema::table('community_groups', function (Blueprint $table) {
            $table->boolean('moderators_can_message')->default(false)->after('moderators_can_remove');
        });

        Schema::table('group_memberships', function (Blueprint $table) {
            // About events: all, changes or none.
            $table->string('event_email', 16)->default('all')->after('status');
            $table->boolean('announcement_email')->default(true)->after('event_email');
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            // Off stops email from every group.
            $table->boolean('event_email')->default(true);
        });

        Schema::table('reports', function (Blueprint $table) {
            // The reported message, so that an administrator can take it off the page.
            $table->foreignId('group_message_id')->nullable()->constrained('group_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', fn (Blueprint $table) => $table->dropConstrainedForeignId('group_message_id'));
        Schema::table('user_profiles', fn (Blueprint $table) => $table->dropColumn('event_email'));
        Schema::table('group_memberships', fn (Blueprint $table) => $table->dropColumn(['event_email', 'announcement_email']));
        Schema::table('community_groups', fn (Blueprint $table) => $table->dropColumn('moderators_can_message'));
        Schema::dropIfExists('group_notices');
        Schema::dropIfExists('group_messages');
    }
};
