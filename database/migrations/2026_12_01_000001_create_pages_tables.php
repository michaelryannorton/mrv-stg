<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191)->unique();
            $table->string('name');
            $table->timestamp('offline_at')->nullable();
            $table->timestamps();
        });

        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 10)->default('en');
            $table->string('title');
            $table->string('description', 500)->default('');
            $table->longText('data');
            // The page as a visitor gets it, made when it is published or scheduled. Empty for a draft.
            $table->longText('prepared')->nullable();
            $table->json('block_versions');
            $table->unsignedInteger('revision')->default(1);
            // Empty: a draft. Past: published then. Future: scheduled.
            $table->timestamp('publish_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['page_id', 'locale', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
