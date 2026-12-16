<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venues', function (Blueprint $table) {
            // What is known of the place itself (step-free entrance, restrooms, parking, seating, shade, noise,
            // languages, notes), in the same fields an event keeps. Set by an administrator; an event that says
            // nothing of its own shows these.
            $table->json('access')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('venues', function (Blueprint $table) {
            $table->dropColumn('access');
        });
    }
};
