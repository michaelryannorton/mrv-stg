<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lets an event belong to a group. Both new columns are empty for every event already there, which leaves those
// events as public as they were. Event's global scope decides what an event with a group is visible to.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Not nulled on delete: losing the group must never turn a private event into an ordinary one.
            $table->foreignId('community_group_id')->nullable()->after('organizer_id')->constrained('community_groups')->restrictOnDelete();
            $table->string('group_audience', 16)->nullable()->after('community_group_id');
            // Where to join online. Shown to the group's members only.
            $table->text('join_url')->nullable()->after('ticket_url');
            $table->index(['community_group_id', 'start_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropForeign(['community_group_id']);
            $table->dropIndex(['community_group_id', 'start_at']);
            $table->dropColumn(['community_group_id', 'group_audience', 'join_url']);
        });
    }
};
