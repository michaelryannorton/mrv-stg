<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The "confirm your details" reminder email: a row for each reminder sent (and when it was answered), and the
 * one-time sign-in links that the page after confirming offers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_reminders', function (Blueprint $table) {
            $table->id();
            // The kind of record (market) and its id, as in App\Support\Details\Kinds.
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'user_id', 'sent_at'], 'detail_reminders_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_reminders');
    }
};
