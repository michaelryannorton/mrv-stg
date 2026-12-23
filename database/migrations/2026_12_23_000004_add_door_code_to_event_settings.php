<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A code read out or shown at the door, asked of a member who marks themselves present. */
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->boolean('require_code')->default(false)->after('self_check_in');
            $table->string('check_in_code', 6)->nullable()->after('require_code');
        });
        Schema::table('event_checkins', function (Blueprint $table) {
            $table->boolean('used_code')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('event_checkins', fn (Blueprint $table) => $table->dropColumn('used_code'));
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn(['require_code', 'check_in_code']));
    }
};
