<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Local Arts: artists, artworks (many to many), their pictures, and the changes artists propose to their pages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $table) {
            $table->id();
            // The last part of the public address; kept for the life of the record.
            $table->string('code', 16)->unique();
            $table->string('name', 150);
            $table->boolean('is_group')->default(false);
            $table->string('role', 150)->default('');
            $table->string('based_in', 150)->default('');
            $table->string('website', 500)->default('');
            $table->json('links')->nullable();
            $table->text('bio')->nullable();
            $table->boolean('is_memorial')->default(false);
            // Hidden: never public. Withheld: not public once the invite-only gate is off (permission not given).
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_withheld')->default(false);
            // The artist's own account, when they have one.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('artworks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('title', 200);
            $table->string('type', 40);
            $table->string('subtype', 150)->default('');
            $table->string('town', 80);
            $table->string('venue', 200)->default('');
            $table->string('address', 250)->default('');
            $table->decimal('latitude', 9, 5)->nullable();
            $table->decimal('longitude', 9, 5)->nullable();
            // recorded, address (found from the street address) or approximate (ZIP code centre)
            $table->string('precision', 12)->nullable();
            $table->string('status', 12)->default('current');
            $table->string('access', 150)->default('');
            $table->string('access_notes', 500)->default('');
            $table->string('setting', 80)->default('');
            $table->string('year', 20)->default('');
            $table->string('materials', 250)->default('');
            $table->string('dimensions', 200)->default('');
            $table->text('description')->nullable();
            $table->json('themes')->nullable();
            // Who made it, in words, when no artist record is linked.
            $table->string('credit', 200)->default('');
            $table->string('program', 200)->default('');
            $table->string('commissioned_by', 250)->default('');
            $table->string('hosted_by', 200)->default('');
            $table->string('funded_by', 250)->default('');
            $table->boolean('route66')->default(false);
            $table->json('sources')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_withheld')->default(false);
            $table->timestamps();
        });

        Schema::create('artist_artwork', function (Blueprint $table) {
            $table->foreignId('artwork_id')->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['artwork_id', 'artist_id']);
        });

        Schema::create('art_pictures', function (Blueprint $table) {
            $table->id();
            // A picture of an artwork, or (with no artwork) of an artist: a portrait or other work.
            $table->foreignId('artwork_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('artist_id')->nullable()->constrained()->cascadeOnDelete();
            // Either an upload in the picture library or the address of a picture elsewhere.
            $table->foreignId('media_id')->nullable()->constrained('media')->restrictOnDelete();
            $table->string('url', 1000)->default('');
            $table->string('link', 1000)->default('');
            $table->string('credit', 300)->default('');
            $table->string('license', 60)->default('');
            // Permission to publish has been given.
            $table->boolean('approved')->default(false);
            // Sent by an artist and not yet looked at: shown to nobody on the public pages.
            $table->boolean('in_review')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('artist_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes');
            // pending, approved or declined
            $table->string('status', 10)->default('pending');
            $table->string('note', 500)->default('');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'artist_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_changes');
        Schema::dropIfExists('art_pictures');
        Schema::dropIfExists('artist_artwork');
        Schema::dropIfExists('artworks');
        Schema::dropIfExists('artists');
    }
};
