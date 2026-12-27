<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Photos (with their captions), questions to organizers, event feedback and requests to join can be held by the site like topics. */
    private const TABLES = ['group_photos', 'group_questions', 'event_feedback', 'group_applications'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('screened_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['screened_at']);
                $t->dropColumn('screened_at');
            });
        }
    }
};
