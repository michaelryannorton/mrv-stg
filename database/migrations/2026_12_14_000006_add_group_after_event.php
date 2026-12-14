<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_settings', function (Blueprint $table) {
            $table->boolean('outdoors')->default(false);
            // A row of the weather database's `cities`, so there is no foreign key.
            $table->unsignedInteger('weather_city_id')->nullable();
        });

        Schema::create('event_feedback', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('comment')->nullable();
            // The name is not shown to those who run the event. The row keeps it, so the writer can change it.
            $table->boolean('anonymous')->default(false);
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        Schema::create('group_export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->unsignedInteger('rows');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_export_logs');
        Schema::dropIfExists('event_feedback');
        Schema::table('event_settings', function (Blueprint $table) {
            $table->dropColumn(['outdoors', 'weather_city_id']);
        });
    }
};
