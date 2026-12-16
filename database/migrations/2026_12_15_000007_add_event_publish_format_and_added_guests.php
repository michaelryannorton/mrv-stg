<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            // When a draft is published by itself, and whether the description is read as formatted text.
            $table->timestamp('publish_at')->nullable();
            $table->boolean('formatted')->default(false);
        });

        // People a leader or host put on an event's list who have no account here, or who came to the door.
        // A name and nothing else; the names are deleted ninety days after the event.
        Schema::create('event_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('walk_in')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_guests');
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropColumn(['publish_at', 'formatted']);
        });
    }
};
