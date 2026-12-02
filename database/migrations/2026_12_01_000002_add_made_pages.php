<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A page made in the editor, at an address its maker chose. The built-in pages (front page, Activities,
        // Geocaching) stay `made = false`: their addresses belong to the code.
        Schema::table('pages', function (Blueprint $table) {
            $table->boolean('made')->default(false)->after('name');
            $table->foreignId('created_by')->nullable()->after('made')->constrained('users')->nullOnDelete();
        });

        // The old address of a made page that was given a new one. It answers with a permanent redirect.
        Schema::create('page_redirects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('from_path', 191)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_redirects');
        Schema::table('pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('made');
        });
    }
};
