<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_messages', function (Blueprint $table) {
            // When an announcement is to go, and when its email was queued. An announcement with no send time was queued when written.
            $table->timestamp('send_at')->nullable()->after('body');
            $table->timestamp('queued_at')->nullable()->after('send_at');
            $table->index(['send_at', 'queued_at']);
        });

        Schema::table('group_notices', function (Blueprint $table) {
            // Sent inside a person's summary email, after the one that carried it: the daily limit counts the summary once.
            $table->boolean('in_digest')->default(false);
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            // Hours of the day in Pacific time, 0 to 23, between which no email from groups is sent; both null is off.
            $table->unsignedTinyInteger('quiet_from')->nullable();
            $table->unsignedTinyInteger('quiet_until')->nullable();
            // One summary each morning in place of separate email about new events, conversations, replies and announcements.
            $table->boolean('email_digest')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('group_notices', fn (Blueprint $table) => $table->dropColumn('in_digest'));
        Schema::table('user_profiles', fn (Blueprint $table) => $table->dropColumn(['quiet_from', 'quiet_until', 'email_digest']));
        Schema::table('group_messages', function (Blueprint $table) {
            $table->dropIndex(['send_at', 'queued_at']);
            $table->dropColumn(['send_at', 'queued_at']);
        });
    }
};
