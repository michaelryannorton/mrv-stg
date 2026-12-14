<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A calendar link carries a signature over this number, so raising it stops the old link.
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->boolean('calendar_on')->default(false);
            $table->unsignedInteger('calendar_version')->default(0);
        });

        Schema::table('event_settings', function (Blueprint $table) {
            $table->string('signup_url', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn('signup_url'));
        Schema::table('user_profiles', fn (Blueprint $table) => $table->dropColumn(['calendar_on', 'calendar_version']));
    }
};
