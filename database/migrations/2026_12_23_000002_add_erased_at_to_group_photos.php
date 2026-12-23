<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When an administrator deleted the picture files of a removed photo. The row stays, so that the removal, any report
     * and the moderation log still point to something.
     */
    public function up(): void
    {
        Schema::table('group_photos', function (Blueprint $table) {
            $table->timestamp('erased_at')->nullable()->after('removed_at');
        });
    }

    public function down(): void
    {
        Schema::table('group_photos', function (Blueprint $table) {
            $table->dropColumn('erased_at');
        });
    }
};
