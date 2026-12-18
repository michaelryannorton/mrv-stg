<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Joining a group by application: the questions a group asks, one row for each time a person asks, an append-only log of
 * what happened to each request, and the two things a membership remembers about it. MySQL does not roll back a column
 * or table made before a later step fails, so each step checks first and a second run does nothing twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::hasColumn('community_groups', 'join_questions') || Schema::table('community_groups', function (Blueprint $table) {
            // Up to three questions asked of a person who asks to join, in the same shape as an event's questions.
            $table->json('join_questions')->nullable();
        });

        Schema::hasTable('group_applications') || Schema::create('group_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            // The row outlives the account; it is then a request from nobody in particular.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('pending');
            $table->text('note')->nullable();
            $table->json('answers')->nullable();
            $table->timestamp('rules_agreed_at')->nullable();
            $table->text('decline_message')->nullable();
            // Answers are never deleted here. Once a request is closed, or the membership ends, they are hidden from everyone but an administrator.
            $table->timestamp('answers_hidden_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamps();
            $table->index(['community_group_id', 'status']);
            $table->index(['user_id', 'community_group_id']);
        });

        Schema::hasTable('group_application_events') || Schema::create('group_application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_application_id')->constrained('group_applications')->cascadeOnDelete();
            $table->foreignId('community_group_id')->constrained('community_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            // submitted, edited, withdrawn, approved, declined, superseded. A row is never changed or removed.
            $table->string('kind', 16);
            $table->boolean('batch')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });
        // Named by hand: the name Laravel would make for the first is 65 characters, and MySQL allows 64. Each is checked
        // first, so that a table left without its indexes by an earlier failed run gets them.
        Schema::hasIndex('group_application_events', 'gae_group_kind_created_index') || Schema::table('group_application_events', function (Blueprint $table) {
            $table->index(['community_group_id', 'kind', 'created_at'], 'gae_group_kind_created_index');
        });
        Schema::hasIndex('group_application_events', 'gae_user_group_index') || Schema::table('group_application_events', function (Blueprint $table) {
            $table->index(['user_id', 'community_group_id'], 'gae_user_group_index');
        });

        Schema::hasColumn('group_notices', 'group_application_id') || Schema::table('group_notices', function (Blueprint $table) {
            // The request a message to a leader, or to the person who asked, is about.
            $table->foreignId('group_application_id')->nullable()->constrained('group_applications')->cascadeOnDelete();
        });
        Schema::hasColumn('group_memberships', 'group_application_id') || Schema::table('group_memberships', function (Blueprint $table) {
            // How a person came in, where they came in by asking, beside the invitation id.
            $table->foreignId('group_application_id')->nullable()->constrained('group_applications')->nullOnDelete();
        });
        Schema::hasColumn('group_memberships', 'join_request_mail') || Schema::table('group_memberships', function (Blueprint $table) {
            // A leader's choice of mail about requests to join: every request, the first after none was waiting, or none.
            $table->string('join_request_mail', 12)->default('every');
        });
    }

    public function down(): void
    {
        Schema::table('group_notices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_application_id');
        });
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn('join_request_mail');
            $table->dropConstrainedForeignId('group_application_id');
        });
        Schema::dropIfExists('group_application_events');
        Schema::dropIfExists('group_applications');
        Schema::table('community_groups', function (Blueprint $table) {
            $table->dropColumn('join_questions');
        });
    }
};
