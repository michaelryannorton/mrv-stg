<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row each time a person is first refused a post for posting too often in a group (not for each try while they wait). */
    public function up(): void
    {
        Schema::create('posting_limit_hits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('community_group_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['community_group_id', 'created_at']);
            $table->index(['user_id', 'community_group_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posting_limit_hits');
    }
};
