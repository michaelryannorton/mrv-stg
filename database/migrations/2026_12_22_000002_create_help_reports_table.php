<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_resource_id')->constrained('help_resources')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('description');
            $table->string('status', 10)->default('open');
            $table->date('handled_on')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_reports');
    }
};
