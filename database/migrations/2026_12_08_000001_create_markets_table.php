<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Farmers markets, edited at /manage/markets. Filled once from the weather database by `markets:import`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name', 200);
            $table->string('city', 80);
            $table->string('region', 80);
            $table->string('venue_name', 200)->default('');
            $table->string('address', 250)->default('');
            $table->decimal('latitude', 11, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->string('description', 500)->default('');
            $table->text('why_visit')->nullable();
            $table->string('location_notes', 500)->default('');
            $table->string('parking_notes', 500)->default('');
            // Own wording for the days-and-hours line; empty means the line is built from the seasons.
            $table->string('schedule_text', 300)->default('');
            $table->json('seasons');
            $table->json('closed_dates')->nullable();
            $table->boolean('needs_check')->default(false);
            $table->string('check_note', 500)->default('');
            $table->date('checked_on')->nullable();
            $table->json('products')->nullable();
            $table->json('programs')->nullable();
            $table->string('website', 500)->default('');
            $table->json('links')->nullable();
            $table->string('phone', 50)->default('');
            $table->string('email', 150)->default('');
            $table->string('operator_name', 200)->default('');
            // Never sent to a public page.
            $table->text('internal_notes')->nullable();
            $table->json('sources')->nullable();
            // The record as it was imported, so nothing the screens do not edit is lost.
            $table->json('imported')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('markets');
    }
};
