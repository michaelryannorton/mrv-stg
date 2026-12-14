<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_topics', function (Blueprint $table) {
            // choice or date; null for a topic with no poll.
            $table->string('poll_kind', 8)->nullable();
            $table->boolean('poll_multiple')->default(false);
            $table->timestamp('poll_closed_at')->nullable();
        });

        Schema::create('group_poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_topic_id')->constrained('group_topics')->cascadeOnDelete();
            $table->string('label', 100)->nullable();
            // A date poll's choice is a day, and perhaps a time, as the valley's clocks show them.
            $table->date('on_date')->nullable();
            $table->string('at_time', 5)->nullable();
            $table->unsignedTinyInteger('position');
        });

        Schema::create('group_poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_poll_option_id')->constrained('group_poll_options')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['group_poll_option_id', 'user_id']);
        });

        // On a topic or on a reply. Each unique index binds only the rows that have its column.
        Schema::create('group_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_topic_id')->nullable()->constrained('group_topics')->cascadeOnDelete();
            $table->foreignId('group_reply_id')->nullable()->constrained('group_replies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->timestamps();
            $table->unique(['group_topic_id', 'user_id', 'kind']);
            $table->unique(['group_reply_id', 'user_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_reactions');
        Schema::dropIfExists('group_poll_votes');
        Schema::dropIfExists('group_poll_options');
        Schema::table('group_topics', function (Blueprint $table) {
            $table->dropColumn(['poll_kind', 'poll_multiple', 'poll_closed_at']);
        });
    }
};
