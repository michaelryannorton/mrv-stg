<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept beside the event, not on it: the public events list reads the event's own venue and picture.
        Schema::table('event_settings', function (Blueprint $table) {
            $table->foreignId('venue_id')->nullable()->constrained('venues')->nullOnDelete();
            $table->json('access')->nullable();
            $table->string('ages', 8)->nullable();
            $table->boolean('photos')->default(false);
            $table->string('picture_key', 40)->nullable();
            $table->json('picture_widths')->nullable();
            $table->string('picture_alt', 200)->nullable();
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', fn (Blueprint $table) => $table->dropConstrainedForeignId('event_id'));
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('venue_id');
            $table->dropColumn(['access', 'ages', 'photos', 'picture_key', 'picture_widths', 'picture_alt']);
        });
    }
};
