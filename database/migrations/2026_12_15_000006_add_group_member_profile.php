<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What a person says about themselves inside one group: a name they go by, a few words of introduction, a tag of their own. */
    public function up(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->string('nickname', 40)->nullable();
            $table->text('introduction')->nullable();
            $table->string('member_tag', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropColumn(['nickname', 'introduction', 'member_tag']);
        });
    }
};
