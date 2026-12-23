<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who came to an event, as noted once by one of the people who ran it afterwards. Read by administrators only, to see
     * how engagement is going; never shown to a group's leaders or members. A person who deletes their account stays
     * in the counts without a name (user_id becomes null).
     */
    public function up(): void
    {
        Schema::create('event_attendance_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained('events')->cascadeOnDelete();
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('others_came')->nullable();
            $table->timestamps();
        });

        Schema::create('event_attendance_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('came');
            $table->timestamp('created_at')->nullable();
            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_attendance_marks');
        Schema::dropIfExists('event_attendance_notes');
    }
};
