<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Places that the public pages list as cards, grouped by `collection` (the first is `museums`). Filled from
 * resources/data/museums/museums.json by `museums:import`. Public pages read it only through
 * App\Support\Listings\ListingDirectory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->string('collection', 40);
            $table->string('slug', 120);
            // The id the research gave it (M0001), so the import knows a record it has already added.
            $table->string('source_id', 40)->nullable();
            $table->string('name', 200);
            $table->string('community', 80);
            $table->string('category', 100)->default('');
            $table->string('topic', 40)->default('');
            $table->string('summary', 500)->default('');
            $table->string('highlights', 600)->default('');
            $table->string('street_address', 250)->default('');
            $table->string('operator', 200)->default('');
            $table->json('alternate_names')->nullable();
            $table->string('visit_mode', 40)->default('unknown');
            $table->string('hours', 500)->default('');
            $table->string('admission_kind', 20)->default('unknown');
            $table->decimal('adult_usd', 8, 2)->nullable();
            $table->json('admission')->nullable();
            $table->string('phone', 50)->default('');
            $table->string('email', 150)->default('');
            // The research's notes for a visitor; shown as research, not as the museum's own word.
            $table->text('visit_notes')->nullable();
            $table->json('extras')->nullable();
            $table->boolean('needs_check')->default(false);
            $table->date('checked_on')->nullable();
            $table->json('sources')->nullable();
            // Kept for later map work; no public page sends them.
            $table->decimal('latitude', 11, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            // Never sent to a public page.
            $table->text('internal_notes')->nullable();
            $table->json('research')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['collection', 'slug']);
            $table->unique(['collection', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
