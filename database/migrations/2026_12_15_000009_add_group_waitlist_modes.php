<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            // What happens when a place opens: the next person is moved up, is offered it for a time, or a leader chooses.
            $table->string('waitlist_mode', 8)->default('auto');
            $table->unsignedSmallInteger('offer_hours')->default(24);
        });
        Schema::table('event_responses', function (Blueprint $table) {
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('offer_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_responses', function (Blueprint $table) {
            $table->dropColumn(['offered_at', 'offer_expires_at']);
        });
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropColumn(['waitlist_mode', 'offer_hours']);
        });
    }
};
