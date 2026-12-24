<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A private notes box on artists and shows, for staff to keep track of unstructured things. Never sent to a public page and
 * never to the artist: the artist's own page reads only the fields in ArtistChange::FIELDS.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['artists', 'art_shows'] as $name) {
            if (! Schema::hasColumn($name, 'internal_notes')) {
                Schema::table($name, fn (Blueprint $table) => $table->text('internal_notes')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['artists', 'art_shows'] as $name) {
            if (Schema::hasColumn($name, 'internal_notes')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('internal_notes'));
            }
        }
    }
};
