<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A group's repeating events. Kept apart from event_series, which is for public listings.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_event_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 16);
            // The date the rule counts from, and which place in the series that date has.
            $table->date('anchor_date');
            $table->unsignedInteger('anchor_index')->default(0);
            // The place the next date to be made will have.
            $table->unsignedInteger('next_index')->default(0);
            $table->date('until')->nullable();
            $table->timestamp('ended_at')->nullable();
            // What a new date starts with: the form's values, without the date.
            $table->json('details');
            $table->timestamps();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('group_series_id')->nullable()->after('group_audience')->constrained('group_event_series')->nullOnDelete();
            $table->unsignedInteger('series_index')->nullable()->after('group_series_id');
            // Changed on its own, so a change to the later dates passes it by.
            $table->boolean('series_exception')->default(false)->after('series_index');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_series_id');
            $table->dropColumn(['series_index', 'series_exception']);
        });
        Schema::dropIfExists('group_event_series');
    }
};
