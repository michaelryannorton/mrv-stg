<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What a public group page says, and each leader's or host's choice about being named on one. */
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->boolean('show_member_count')->default(true);
            $table->string('who_for', 300)->nullable();
            $table->string('cost_note', 200)->nullable();
            $table->string('experience_note', 200)->nullable();
            $table->string('access_note', 500)->nullable();
            $table->string('languages', 100)->nullable();
        });
        Schema::table('group_memberships', function (Blueprint $table) {
            // Null until the person has been told and has answered. Only true names them.
            $table->boolean('named_publicly')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn(['show_member_count', 'who_for', 'cost_note', 'experience_note', 'access_note', 'languages']);
        });
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn('named_publicly');
        });
    }
};
