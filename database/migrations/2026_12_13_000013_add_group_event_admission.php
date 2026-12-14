<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->boolean('invite_only')->default(false);
            $table->boolean('approval')->default(false);
            // How many people one member may bring. Zero is none.
            $table->unsignedTinyInteger('guest_limit')->default(0);
            // Sign-up times are counted back from the start, so that they hold for every date of a repeating event.
            $table->unsignedSmallInteger('opens_days')->nullable();
            $table->unsignedSmallInteger('closes_hours')->nullable();
        });

        Schema::table('event_responses', function (Blueprint $table) {
            // One entry for each guest: their first name, or an empty string. Guests have no account.
            $table->json('guests')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('refused_at')->nullable();
        });

        // Who a leader or host asked to an event: one date, or every date of a series.
        Schema::create('event_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('group_series_id')->nullable()->constrained('group_event_series')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
            $table->unique(['group_series_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_invites');
        Schema::table('event_responses', fn (Blueprint $table) => $table->dropColumn(['guests', 'approved_at', 'refused_at']));
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn(['invite_only', 'approval', 'guest_limit', 'opens_days', 'closes_hours']));
    }
};
