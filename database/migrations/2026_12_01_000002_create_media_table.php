<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            // Folder name on the public disk, made at random: media/<key>/<width>.webp
            $table->string('key', 40)->unique();
            $table->string('original_name');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('widths');
            $table->unsignedBigInteger('bytes');
            $table->string('alt', 300)->default('');
            $table->string('caption', 500)->default('');
            $table->string('credit', 300)->default('');
            $table->string('license', 20)->default('');
            $table->string('source_url', 2000)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
