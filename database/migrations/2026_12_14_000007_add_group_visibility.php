<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Who outside a group sees it. Hidden until a leader chooses otherwise, so nothing becomes public by this change. */
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->string('visibility', 10)->default('hidden');
        });
    }

    public function down(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('visibility');
        });
    }
};
