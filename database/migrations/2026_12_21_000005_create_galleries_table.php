<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Art galleries, gallery-adjacent places (studios, sculpture gardens) and art groups and programs. Filled from
 * resources/data/galleries/galleries.json by `galleries:import`. Public pages read it only through
 * App\Support\Galleries\GalleryDirectory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('galleries', function (Blueprint $table) {
            $table->id();
            // The id the research gave it (GA-001), so the import knows a record it has already added.
            $table->string('source_id', 20)->unique();
            $table->string('slug', 120)->unique();
            $table->string('name', 200);
            $table->string('city', 100)->default('');
            $table->string('area', 60)->default('');
            // gallery, adjacent (a studio, garden or pottery place) or program (a group, art walk or residency).
            $table->string('kind', 12)->default('gallery');
            // The research state: gallery_candidate, adjacent_candidate, program, hold, historical, group or related.
            // Only the first three are ever shown.
            $table->string('state', 24)->default('hold');
            $table->string('venue_type', 100)->default('');
            $table->string('location', 250)->default('');
            // The hours or access as the place posted them, as free text.
            $table->string('hours_note', 500)->default('');
            // posted, check or appointment: how far to trust the hours text.
            $table->string('visit', 12)->default('check');
            $table->string('focus', 300)->default('');
            // The visitor's wording. Empty until someone has written it.
            $table->text('summary')->nullable();
            $table->string('phone', 50)->default('');
            $table->string('email', 150)->default('');
            // False for a personal address or number: kept for staff, never sent to a public page.
            $table->boolean('show_contact')->default(true);
            $table->json('sources')->nullable();
            $table->date('checked_on')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('galleries')->nullOnDelete();
            $table->string('relationship', 40)->default('');
            // Set when the same place is already shown on the Museums page (museum) or the public art pages (art).
            $table->string('elsewhere_kind', 12)->default('');
            $table->string('elsewhere_slug', 120)->default('');
            // From the research; never sent to a public page.
            $table->text('editorial_note')->nullable();
            $table->text('verification_note')->nullable();
            $table->boolean('needs_check')->default(true);
            // Kept for later map work; no public page sends them.
            $table->decimal('latitude', 11, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('is_hidden')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_hidden', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('galleries');
    }
};
