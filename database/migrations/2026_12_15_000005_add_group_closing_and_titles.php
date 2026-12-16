<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A group closing on a set date with notice to its members, and a leadership title that carries no access. */
    public function up(): void
    {
        Schema::table('community_groups', function (Blueprint $table) {
            $table->timestamp('closing_at')->nullable();
            $table->text('closing_note')->nullable();
            $table->foreignId('closing_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closing_reminded_at')->nullable();
        });
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->string('title', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn('title');
        });
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closing_by');
            $table->dropColumn(['closing_at', 'closing_note', 'closing_reminded_at']);
        });
    }
};
