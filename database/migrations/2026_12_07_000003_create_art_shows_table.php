<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Local Arts: shows (an artist's work on view somewhere for a time) and the artists in each. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('art_shows', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('venue', 200);
            $table->string('town', 80)->default('');
            $table->string('address', 250)->default('');
            // No end date means the show is still on.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('details', 1000)->default('');
            $table->string('url', 500)->default('');
            // waiting (sent by an artist, never shown), published, or declined
            $table->string('status', 10)->default('published');
            // An artist's change to a published show, until someone approves or declines it.
            $table->json('proposed')->nullable();
            // Set when what the artist last sent was declined; may be an empty string.
            $table->string('note', 500)->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            // The artist account whose show or change is waiting.
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('art_show_artist', function (Blueprint $table) {
            $table->foreignId('art_show_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->primary(['art_show_id', 'artist_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('art_show_artist');
        Schema::dropIfExists('art_shows');
    }
};
