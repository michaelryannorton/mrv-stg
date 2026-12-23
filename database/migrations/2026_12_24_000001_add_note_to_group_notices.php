<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A short reason a leader wrote for a notice, shown in the email (used for a changed waiver). */
    public function up(): void
    {
        Schema::table('group_notices', function (Blueprint $table) {
            $table->string('note', 200)->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('group_notices', fn (Blueprint $table) => $table->dropColumn('note'));
    }
};
