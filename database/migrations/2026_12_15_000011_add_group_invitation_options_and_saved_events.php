<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            // All off unless the group's owner turns them on.
            $table->boolean('members_may_invite')->default(false);
            $table->boolean('bulk_invites')->default(false);
            $table->boolean('invite_followups')->default(false);
        });
        Schema::table('group_invitations', function (Blueprint $table) {
            // An invitation that is itself a reminder, so that nobody is reminded twice.
            $table->boolean('reminded')->default(false);
        });

        // Events a member kept in a list of their own. Nobody else sees the list.
        Schema::create('saved_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_events');
        Schema::table('group_invitations', fn (Blueprint $table) => $table->dropColumn('reminded'));
        Schema::table('community_groups', fn (Blueprint $table) => $table->dropColumn(['members_may_invite', 'bulk_invites', 'invite_followups']));
    }
};
