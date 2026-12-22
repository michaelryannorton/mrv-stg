<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outdoor recreation: parks, trails, lakes, campgrounds, courses, programs and the like. Filled from
 * resources/data/outdoors/outings.json by `outings:import`. Public pages read it only through
 * App\Support\Outdoors\OutingDirectory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outings', function (Blueprint $table) {
            $table->id();
            // The id the research gave it (VV0001), so the import knows a record it has already added.
            $table->string('source_id', 20)->unique();
            $table->string('slug', 120)->unique();
            $table->string('name', 200);
            // The town or the place it sits in (Victorville, Silverwood Lake).
            $table->string('locality', 150)->default('');
            $table->string('region', 80)->default('');
            // local, nearby, regional or boundary: how far from the valley the research puts it.
            $table->string('reach', 12)->default('local');
            $table->string('kind', 30)->default('');
            $table->json('activities')->nullable();
            // listed, check, seasonal, scheduled, permit or hold. A hold is never shown.
            $table->string('access', 12)->default('check');
            // The visitor's wording. Empty until someone has written it; the research note is then shown, labelled.
            $table->text('summary')->nullable();
            $table->text('research_note')->nullable();
            $table->text('access_note')->nullable();
            $table->decimal('miles', 6, 1)->nullable();
            $table->string('distance_basis', 30)->default('');
            $table->string('effort', 40)->default('');
            $table->unsignedInteger('gain_ft')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('outings')->nullOnDelete();
            $table->json('related')->nullable();
            $table->string('map_search', 250)->default('');
            $table->string('location_hint', 250)->default('');
            $table->string('cost_note', 600)->default('');
            $table->text('how_to_participate')->nullable();
            $table->text('access_detail')->nullable();
            $table->json('sources')->nullable();
            $table->boolean('needs_check')->default(false);
            // The date of the research, or of the last time someone confirmed the details.
            $table->date('checked_on')->nullable();
            // Kept for later map work; no public page sends them.
            $table->decimal('latitude', 11, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            // Never sent to a public page.
            $table->text('internal_notes')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_hidden', 'reach']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outings');
    }
};
