<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_photos', function (Blueprint $table) {
            // The person adding it agreed that it may be shown to anyone. Without this it stays with the members.
            $table->timestamp('public_consent_at')->nullable();
            // A leader picked it for the public page.
            $table->timestamp('public_at')->nullable();
            $table->foreignId('public_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('public_note', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('group_photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('public_by');
            $table->dropColumn(['public_consent_at', 'public_at', 'public_note']);
        });
    }
};
