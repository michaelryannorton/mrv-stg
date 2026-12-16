<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            // Kinds of place, each with its own limit, such as adult, child or volunteer. All are free: this site sells nothing.
            $table->json('admissions')->nullable();
            // Whether each guest answers the event's questions too.
            $table->boolean('guest_questions')->default(false);
        });
        Schema::table('event_responses', function (Blueprint $table) {
            $table->string('admission', 8)->nullable();
            // Kept in the order of the guests' names.
            $table->json('guest_admissions')->nullable();
            $table->json('guest_answers')->nullable();
        });
        Schema::table('event_guests', function (Blueprint $table) {
            $table->string('admission', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_guests', fn (Blueprint $table) => $table->dropColumn('admission'));
        Schema::table('event_responses', fn (Blueprint $table) => $table->dropColumn(['admission', 'guest_admissions', 'guest_answers']));
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn(['admissions', 'guest_questions']));
    }
};
