<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Questions asked at sign-up, and a waiver with a record of who accepted which text. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->json('questions')->nullable();
            $table->text('waiver')->nullable();
        });
        Schema::table('event_responses', function (Blueprint $table) {
            $table->json('answers')->nullable();
        });
        Schema::create('event_waiver_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            // The record outlives the account; the name is what was on it then.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->char('version', 64);
            $table->text('body');
            $table->timestamp('accepted_at');
            $table->unique(['event_id', 'user_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_waiver_acceptances');
        Schema::table('event_responses', function (Blueprint $table) {
            $table->dropColumn('answers');
        });
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropColumn(['questions', 'waiver']);
        });
    }
};
