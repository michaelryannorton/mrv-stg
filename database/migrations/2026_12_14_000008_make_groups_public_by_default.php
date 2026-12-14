<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invitation governs joining a group, not seeing it (Michael, 2026-12-14), so a group is public unless a
     * leader chooses otherwise. The groups that are hidden now are hidden by the earlier default, not by a choice.
     */
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->string('visibility', 10)->default('public')->change();
        });
        DB::table('community_groups')->where('visibility', 'hidden')->update(['visibility' => 'public']);
    }

    /** Which groups were hidden before is not kept, so only the default goes back. */
    public function down(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->string('visibility', 10)->default('hidden')->change();
        });
    }
};
