<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Groups (phase 1): invitations and codes, people part way through joining, and what each person accepted.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('email')->nullable();
            $table->string('code_hash', 64)->unique();
            $table->string('role', 20)->default('member');
            $table->unsignedSmallInteger('max_uses')->default(1);
            $table->unsignedSmallInteger('uses')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('group_signups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_invitation_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email');
            $table->string('password');
            $table->string('token_hash', 64)->unique();
            $table->string('terms_version', 40);
            $table->timestamp('adult_confirmed_at');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['group_invitation_id', 'email']);
        });

        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('version', 40);
            $table->timestamp('adult_confirmed_at');
            $table->timestamp('accepted_at');
            $table->unique(['user_id', 'version']);
        });

        Schema::table('group_memberships', function (Blueprint $table) {
            $table->foreignId('group_invitation_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_invitation_id');
        });
        Schema::dropIfExists('terms_acceptances');
        Schema::dropIfExists('group_signups');
        Schema::dropIfExists('group_invitations');
    }
};
