<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_photos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            // A photo of an event follows who may see the event.
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('key', 24);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('caption', 200)->nullable();
            $table->timestamp('held_at')->nullable();
            $table->string('held_reason', 20)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['community_group_id', 'removed_at', 'id'], 'group_photos_list_index');
        });

        Schema::create('group_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // The name shown and given to a download; the file on disk has another.
            $table->string('name', 150);
            $table->string('key', 24);
            $table->unsignedInteger('bytes');
            $table->timestamps();
        });

        Schema::create('group_guides', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->timestamps();
        });

        foreach (['reports', 'moderation_log'] as $records) {
            Schema::table($records, function (Blueprint $table) {
                $table->foreignId('group_photo_id')->nullable()->constrained('group_photos')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['reports', 'moderation_log'] as $records) {
            Schema::table($records, function (Blueprint $table) {
                $table->dropConstrainedForeignId('group_photo_id');
            });
        }
        Schema::dropIfExists('group_guides');
        Schema::dropIfExists('group_files');
        Schema::dropIfExists('group_photos');
    }
};
