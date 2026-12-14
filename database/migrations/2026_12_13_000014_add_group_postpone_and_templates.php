<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set when an event is put off with no new date, and cleared when it gets one.
        Schema::table('event_settings', fn (Blueprint $table) => $table->timestamp('postponed_at')->nullable());

        // An event's details, saved under a name to start new events from.
        Schema::create('group_event_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('details');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['community_group_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_event_templates');
        Schema::table('event_settings', fn (Blueprint $table) => $table->dropColumn('postponed_at'));
    }
};
