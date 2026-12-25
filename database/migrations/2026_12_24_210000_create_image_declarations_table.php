<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who declared, and when, that an uploaded image was not created or altered by AI tools. One row for each image added,
 * pointing at what the upload made (a picture on a record, a library picture, a group photo and so on). Images added
 * before this table existed have no row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('image_declarations')) {
            return;
        }

        Schema::create('image_declarations', function (Blueprint $table) {
            $table->id();
            // The kind of thing the image became (listing_picture, art_picture, place_picture, media, group_photo ...).
            $table->string('subject', 30);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // upload (the box ticked at the form), import (a research file that states it) or audit (an administrator's check).
            $table->string('source', 10)->default('upload');
            // Which wording the person saw; the wordings are in App\Support\Pictures\ImageDeclaration.
            $table->unsignedSmallInteger('statement_version');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_declarations');
    }
};
