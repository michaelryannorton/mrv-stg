<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Help available in the High Desert: programs, referrals and directories. Filled from resources/data/help/resources.json
 * by `help:import`. Public pages read it only through App\Support\FindHelp\HelpDirectory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_resources', function (Blueprint $table) {
            $table->id();
            // The id the research gave it (HD-001), so the import knows a record it has already added.
            $table->string('source_id', 20)->unique();
            $table->string('slug', 120)->unique();
            $table->string('name', 200);
            // local, county, state or national.
            $table->string('scope', 10)->default('local');
            // direct, directory, referral, benefits, reporting or crisis.
            $table->string('type', 12)->default('direct');
            $table->text('description');
            // How to start, or where to ask for a referral.
            $table->text('intake')->nullable();
            $table->string('phone', 50)->default('');
            $table->string('email', 150)->default('');
            // False for an email that names a person: kept for staff, never sent to a public page.
            $table->boolean('show_email')->default(true);
            $table->string('address', 250)->default('');
            // False hides one record's address from every public page.
            $table->boolean('show_address')->default(true);
            $table->string('cta_url', 1000)->default('');
            // True when the outside link goes to a list of providers, not to the provider.
            $table->boolean('cta_directory')->default(false);
            // Category ids from resources/data/help/categories.json (FOOD.PANTRY) and service area ids (victorville, county, state).
            $table->json('categories')->nullable();
            $table->json('areas')->nullable();
            $table->json('audience')->nullable();
            $table->string('hours', 500)->default('');
            $table->text('eligibility')->nullable();
            $table->string('cost', 300)->default('');
            $table->string('languages', 200)->default('');
            $table->string('organization', 200)->default('');
            $table->json('sources')->nullable();
            // What the research's lookup found: source, link, phone and address (returned, failed, match, no_match). Staff only.
            $table->json('evidence')->nullable();
            // pending (listed from published sources, nobody confirmed), ready (an editor confirmed it), hold (a lead), closed (closed for a time).
            $table->string('status', 10)->default('pending');
            $table->date('closed_until')->nullable();
            $table->boolean('urgent')->default(false);
            $table->string('priority', 10)->default('standard');
            // Lower numbers are confirmed first: the handoff's order of needs, with records whose lookup failed ahead of the others.
            $table->unsignedSmallInteger('queue_rank')->default(500);
            $table->date('confirmed_on')->nullable();
            // phone, visit, email or provider_page.
            $table->string('confirmed_method', 20)->default('');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('checked_on')->nullable();
            // Records the research says may be the same or related. Staff only.
            $table->json('related')->nullable();
            $table->text('editorial_note')->nullable();
            $table->text('internal_notes')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_hidden', 'status']);
            $table->index('queue_rank');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_resources');
    }
};
