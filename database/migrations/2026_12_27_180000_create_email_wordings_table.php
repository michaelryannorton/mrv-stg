<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words of an email, or a phrase that emails share, as changed on the Emails screen. An email with no
        // published row here is sent with the words in lang/en/emails.php.
        Schema::create('email_wordings', function (Blueprint $table) {
            $table->id();
            // A template's name, or "phrases." and the phrase's key.
            $table->string('entry', 80);
            // The same as `entry` on a draft and empty on a published row, so an entry has one draft at most.
            $table->string('draft_of', 80)->nullable()->unique();
            // Empty on a published row that put the original words back.
            $table->json('words')->nullable();
            // A fingerprint of the original words when this was written, to tell whether they have changed since.
            $table->string('original', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['entry', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_wordings');
    }
};
