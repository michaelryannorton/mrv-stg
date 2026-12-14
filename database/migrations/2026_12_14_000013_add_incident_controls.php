<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A suspended account cannot sign in. Nothing of it is deleted.
            $table->timestamp('suspended_at')->nullable();
            $table->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('suspended_reason', 200)->nullable();
        });
        Schema::table('community_groups', function (Blueprint $table) {
            $table->timestamp('messages_paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropColumn(['suspended_at', 'suspended_reason']);
        });
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('messages_paused_at');
        });
    }
};
