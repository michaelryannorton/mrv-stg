<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_notices', function (Blueprint $table) {
            // The group a welcome email is from; the other kinds find theirs through an event, a message or a conversation.
            $table->foreignId('community_group_id')->nullable()->after('group_topic_id')->constrained('community_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('group_notices', fn (Blueprint $table) => $table->dropConstrainedForeignId('community_group_id'));
    }
};
