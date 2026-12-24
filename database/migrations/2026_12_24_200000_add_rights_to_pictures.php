<?php

use App\Support\Pictures\PictureRights;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A rights record on each picture of a museum and of public art (logs/2026 1224 1338 Plan For Per Image Rights Tracking And A Picture
 * Requirement Before Make Public.md). `approved` stays and means "ticked for the page"; a public page shows a picture only when it is
 * also Cleared. A picture that was approved and has a license text the project knows becomes Cleared "at import" with no person named;
 * every other picture is Not checked, so an approved picture with no license text stops showing until it is cleared. Safe to run twice.
 */
return new class extends Migration
{
    private const TABLES = ['listing_pictures', 'art_pictures'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'rights_status')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->string('rights_status', 20)->default('not_checked');
                $t->string('rights_basis', 20)->nullable();
                $t->string('rights_evidence', 500)->default('');
                $t->foreignId('rights_checked_by')->nullable()->constrained('users')->nullOnDelete();
                $t->date('rights_checked_on')->nullable();
                $t->date('rights_expires_on')->nullable();
                $t->string('rights_restriction', 40)->default('');
                // import: cleared from the research file, nobody has looked. person: a person cleared or confirmed it.
                $t->string('rights_source', 10)->default('');
                $t->index('rights_status');
                if ($table === 'art_pictures') {
                    $t->string('license_url', 300)->default('');
                    // An artist's own confirmation when they sent the photo: who, when, and the wording they saw.
                    $t->foreignId('rights_given_by')->nullable()->constrained('users')->nullOnDelete();
                    $t->timestamp('rights_given_at')->nullable();
                    $t->string('rights_given_text', 300)->default('');
                }
            });

            DB::table($table)->orderBy('id')->each(function ($row) use ($table) {
                $approved = (bool) $row->approved && ! ($table === 'art_pictures' && $row->in_review);
                DB::table($table)->where('id', $row->id)->update(PictureRights::forImport((string) $row->license, $approved));
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'rights_status')) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropIndex(['rights_status']);
                $t->dropConstrainedForeignId('rights_checked_by');
                if ($table === 'art_pictures') {
                    $t->dropConstrainedForeignId('rights_given_by');
                    $t->dropColumn(['license_url', 'rights_given_at', 'rights_given_text']);
                }
                $t->dropColumn(['rights_status', 'rights_basis', 'rights_evidence', 'rights_checked_on', 'rights_expires_on', 'rights_restriction', 'rights_source']);
            });
        }
    }
};
