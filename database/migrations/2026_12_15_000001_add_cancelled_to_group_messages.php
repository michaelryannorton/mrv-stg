<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_messages', function (Blueprint $table) {
            // An announcement put off to a later time and then called off stays in the leaders' queue, marked cancelled.
            // The reason is one of: author (a leader cancelled it), paused (announcements were paused), cannot_go (its group or
            // its writer could no longer send when its time came).
            $table->timestamp('cancelled_at')->nullable()->after('queued_at');
            $table->string('cancel_reason', 20)->nullable()->after('cancelled_at');
        });

        // Those called off before this change were marked removed; they join the queue as cancelled. The reason was not kept.
        DB::table('group_messages')->whereNotNull('send_at')->whereNull('queued_at')->whereNotNull('removed_at')
            ->update(['cancelled_at' => DB::raw('removed_at'), 'cancel_reason' => 'author', 'removed_at' => null]);
    }

    public function down(): void
    {
        DB::table('group_messages')->whereNotNull('cancelled_at')->whereNull('removed_at')->update(['removed_at' => DB::raw('cancelled_at')]);
        Schema::table('group_messages', fn (Blueprint $table) => $table->dropColumn(['cancelled_at', 'cancel_reason']));
    }
};
