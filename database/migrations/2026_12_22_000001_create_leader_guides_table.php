<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guides for people who lead or want to lead a group. Written for this site and filled from resources/data/leader-guides/
 * by `leader-guides:import`. Public pages read it only through App\Support\Leaders\LeaderGuides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leader_guides', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 200);
            $table->text('summary');
            // The stage of a group's life the guide belongs to (start, first, keep, share, trouble, others).
            $table->string('stage', 12);
            $table->unsignedSmallInteger('position')->default(0);
            // A checklist the page shows under the text, kept in the visitor's browser (readiness or first-gathering), or none.
            $table->string('tool', 20)->nullable();
            $table->longText('body');
            // draft (written, not reviewed) or ready (an editor reviewed it).
            $table->string('status', 10)->default('draft');
            $table->date('reviewed_on')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('checked_on')->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stage', 'position']);
            $table->index(['status', 'is_hidden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leader_guides');
    }
};
