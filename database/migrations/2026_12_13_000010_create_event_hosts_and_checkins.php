<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who runs an event: hosts, and helpers who only check people in. A row covers one date, or a whole series.
        Schema::create('event_hosts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('group_series_id')->nullable()->constrained('group_event_series')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 8);
            $table->string('status', 8);
            $table->timestamps();
            $table->index(['event_id', 'user_id']);
            $table->index(['group_series_id', 'user_id']);
        });

        Schema::create('event_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        // That a person opened an event's online link from the site.
        Schema::create('event_joins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        Schema::table('community_groups', function (Blueprint $table) {
            $table->boolean('members_can_schedule')->default(false)->after('moderators_can_message');
        });
    }

    public function down(): void
    {
        Schema::table('community_groups', fn (Blueprint $table) => $table->dropColumn('members_can_schedule'));
        Schema::dropIfExists('event_joins');
        Schema::dropIfExists('event_checkins');
        Schema::dropIfExists('event_hosts');
    }
};
