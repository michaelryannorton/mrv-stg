<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pictures on the pages of listed places (museums first), each with its credit and license, and where a listing's map
 * point came from. Public pages read pictures only through App\Support\Listings\ListingDirectory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_pictures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media');
            // venue, site, inside, area or history: what the picture shows, so a page can say so.
            $table->string('kind', 12)->default('venue');
            $table->string('caption', 300)->default('');
            $table->string('alt', 300)->default('');
            $table->string('creator', 300)->default('');
            $table->string('provider', 100)->default('');
            $table->string('license', 100)->default('');
            $table->string('license_url', 300)->default('');
            $table->string('source_url', 500)->default('');
            // The id the research gave the picture (A0001), so the import knows one it has already added.
            $table->string('asset_id', 20)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('approved')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['listing_id', 'asset_id']);
        });

        Schema::table('listings', function (Blueprint $table) {
            // research, census, geocodio or staff: who gave the point, so the map can say how sure it is.
            $table->string('coordinate_source', 20)->default('')->after('longitude');
        });
        DB::table('listings')->whereNotNull('latitude')->update(['coordinate_source' => 'research']);
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn('coordinate_source');
        });
        Schema::dropIfExists('listing_pictures');
    }
};
