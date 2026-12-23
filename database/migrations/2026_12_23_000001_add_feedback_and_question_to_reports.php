<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which feedback or question a report is about, so that the leader who reported it can stop seeing it. Reports filed
     * before this change have neither and hide nothing.
     */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('event_feedback_id')->nullable()->after('group_photo_id')->constrained('event_feedback')->nullOnDelete();
            $table->foreignId('group_question_id')->nullable()->after('event_feedback_id')->constrained('group_questions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_feedback_id');
            $table->dropConstrainedForeignId('group_question_id');
        });
    }
};
