<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The kinds of notice for requests to join are 20 characters long and the column held 16. SQLite does not enforce
     * the length, so only MySQL refused the insert (found on staging, 2026-12-18).
     */
    public function up(): void
    {
        Schema::table('group_notices', function (Blueprint $table) {
            $table->string('kind', 32)->change();
        });
    }

    public function down(): void
    {
        // Not narrowed again: a longer kind already stored would be cut or refused.
    }
};
