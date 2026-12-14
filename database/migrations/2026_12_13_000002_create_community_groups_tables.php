<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Groups (phase 1). "community_groups" because GROUPS is a reserved word in MySQL 8.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('summary', 200)->nullable();
            $table->text('description')->nullable();
            $table->text('welcome_message')->nullable();
            $table->text('rules')->nullable();
            $table->string('city', 80)->nullable();
            $table->json('links')->nullable();
            $table->string('picture_key', 40)->nullable();
            $table->json('picture_widths')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('show_member_list')->default(true);
            $table->string('source_url', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('community_group_categories', function (Blueprint $table) {
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['community_group_id', 'category_id'], 'community_group_category_primary');
        });

        Schema::create('group_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->string('status', 20)->default('active');
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['community_group_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_memberships');
        Schema::dropIfExists('community_group_categories');
        Schema::dropIfExists('community_groups');
    }
};
