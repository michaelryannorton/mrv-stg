<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            // Going members may mark themselves present; guests are checked in one by one.
            $table->boolean('self_check_in')->default(false);
            $table->boolean('guest_check_in')->default(false);
        });

        // That one of the guests a member named was there: the member and the place in the list they gave.
        Schema::create('event_guest_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_guest_checkins');
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropColumn(['self_check_in', 'guest_check_in']);
        });
    }
};
