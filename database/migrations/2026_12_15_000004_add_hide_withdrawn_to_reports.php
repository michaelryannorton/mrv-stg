<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the person who reported something chose to see it again. The report itself stays open or closed as it was. */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->timestamp('hide_withdrawn_at')->nullable()->after('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn('hide_withdrawn_at');
        });
    }
};
