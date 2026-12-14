<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whether people outside a group may answer its public events, and the questions they send its organizers. */
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->boolean('outsiders_can_answer')->default(true);
        });
        Schema::create('group_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->text('reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_questions');
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('outsiders_can_answer');
        });
    }
};
