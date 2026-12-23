<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An event with a venue and an online link can offer an online place as well. capacity stays the limit of the room;
     * online_capacity is the limit online (empty: none). A person's answer says which they chose; existing answers stay
     * in person.
     */
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->boolean('online_option')->default(false);
            $table->unsignedSmallInteger('online_capacity')->nullable();
        });
        Schema::table('event_responses', function (Blueprint $table) {
            $table->string('mode', 10)->default('in_person');
        });
    }

    public function down(): void
    {
        Schema::table('event_responses', fn (Blueprint $table) => $table->dropColumn('mode'));
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn(['online_option', 'online_capacity']));
    }
};
