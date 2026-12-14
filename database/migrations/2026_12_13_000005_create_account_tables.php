<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('picture_key', 40)->nullable();
            $table->json('picture_widths')->nullable();
            $table->string('bio', 300)->nullable();
            $table->string('city', 80)->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // An address asked for and not yet confirmed; sign-in uses `email` until it is.
            $table->string('pending_email')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pending_email', 'deletion_requested_at']));
        Schema::dropIfExists('user_profiles');
    }
};
