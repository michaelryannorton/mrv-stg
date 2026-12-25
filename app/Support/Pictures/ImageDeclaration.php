<?php

namespace App\Support\Pictures;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The platform shows only real photographs and images made by people. Every upload of an image carries a ticked box
 * saying it was not created or altered by AI tools; the server refuses the image without it and keeps who ticked it and
 * when. A research file that adds pictures states the same for all of them.
 */
class ImageDeclaration
{
    /** The wording a person saw. A new wording gets a new number; the old one stays so earlier rows can be read. */
    public const STATEMENTS = [
        1 => 'This image was not created or altered by AI tools.',
    ];

    public const VERSION = 1;

    public const MESSAGE = 'Tick the box to confirm the image was not created or altered by AI tools.';

    /** Keeps the declaration for what the upload made. */
    public static function record(string $subject, int $id, ?User $by, string $source = 'upload'): void
    {
        DB::table('image_declarations')->insert([
            'subject' => $subject,
            'subject_id' => $id,
            'user_id' => $by?->id,
            'source' => $source,
            'statement_version' => self::VERSION,
            'created_at' => now(),
        ]);
    }

    /** True when something was declared for it. */
    public static function exists(string $subject, int $id): bool
    {
        return DB::table('image_declarations')->where('subject', $subject)->where('subject_id', $id)->exists();
    }
}
