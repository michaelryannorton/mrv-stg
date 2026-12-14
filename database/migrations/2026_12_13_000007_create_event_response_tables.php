<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a leader chose about sign-up for one event. An event with no row here has no limit and shows its list.
        Schema::create('event_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained('events')->cascadeOnDelete();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('guest_list', 16)->default('members');
            $table->boolean('hide_location')->default(false);
            $table->timestamps();
        });

        // One person's answer to one event. No row means they have not answered.
        Schema::create('event_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('answer', 16);
            $table->boolean('hide_name')->default(false);
            // When the person joined the waitlist, which is the order they leave it in.
            $table->timestamp('waitlisted_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_responses');
        Schema::dropIfExists('event_settings');
    }
};
