<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Holiday Lights: what visitors send through /holiday-lights/add. Nothing here is public until someone publishes it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_submissions', function (Blueprint $table) {
            $table->id();
            // display, event, change (update or remove) or question
            $table->string('kind', 10);
            // waiting, published (a display or event only) or closed (declined, taken down or dealt with)
            $table->string('status', 10)->default('waiting');
            // The sender's own details; never shown to the public.
            $table->string('contact_name', 100);
            $table->string('contact_email', 255);
            $table->json('data');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_submissions');
    }
};
