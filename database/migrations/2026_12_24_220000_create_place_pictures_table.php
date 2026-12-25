<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures on the pages of outdoor places, art galleries and farmers markets, each with its credit, license and rights
 * record (App\Support\Pictures\PictureRights). A row belongs to one record by `pictureable_type` (outing, gallery or
 * market, named by the morph map in AppServiceProvider) and `pictureable_id`. Public pages read pictures only through
 * the directories, which send a picture only when it is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('place_pictures')) {
            return;
        }

        Schema::create('place_pictures', function (Blueprint $table) {
            $table->id();
            $table->string('pictureable_type', 20);
            $table->unsignedBigInteger('pictureable_id');
            $table->foreignId('media_id')->constrained('media');
            // What the picture shows: the keys are in App\Models\PlacePicture::KINDS for each type of record.
            $table->string('kind', 12)->default('place');
            $table->string('caption', 300)->default('');
            $table->string('alt', 300)->default('');
            $table->string('creator', 300)->default('');
            $table->string('provider', 100)->default('');
            $table->string('license', 100)->default('');
            $table->string('license_url', 300)->default('');
            $table->string('source_url', 500)->default('');
            // The id the research gave the picture, so an import knows one it has already added.
            $table->string('asset_id', 20)->nullable();
            $table->boolean('is_main')->default(false);
            // Ticked for the page; a visitor sees it only when its rights are also cleared.
            $table->boolean('approved')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            // The rights record, as on listing_pictures and art_pictures.
            $table->string('rights_status', 12)->default('not_checked');
            $table->string('rights_basis', 20)->nullable();
            $table->text('rights_evidence')->nullable();
            $table->foreignId('rights_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('rights_checked_on')->nullable();
            $table->date('rights_expires_on')->nullable();
            $table->string('rights_restriction', 60)->default('');
            $table->string('rights_source', 10)->default('');
            // A market manager's confirmation that the photo is theirs to share: who, when, and the wording they saw.
            $table->foreignId('rights_given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rights_given_at')->nullable();
            $table->text('rights_given_text')->nullable();
            $table->timestamps();

            $table->index(['pictureable_type', 'pictureable_id']);
            $table->index('rights_status');
            $table->unique(['pictureable_type', 'pictureable_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_pictures');
    }
};
