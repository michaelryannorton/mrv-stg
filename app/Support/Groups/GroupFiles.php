<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupFile;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documents a group's leaders and moderators share with its members. They are stored where the web server cannot reach
 * them, under a name of our own, and only ever downloaded. Nothing scans them for viruses; instead only a short list
 * of kinds is taken, the contents must be the kind the ending says, and a word-processor file must hold no macros.
 */
class GroupFiles
{
    public const MOST = 200;

    public const MAX_KILOBYTES = 10240;

    public const TYPES = ['pdf', 'txt', 'csv', 'docx', 'xlsx', 'pptx', 'odt', 'ods'];

    /** @return array<int, string> the upload's rules; a word-processor file is a zip inside, hence zip among the contents */
    /** The largest file this server takes, which can be less than the site allows. */
    public static function maxBytes(): int
    {
        return (int) min(self::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize());
    }

    public static function rules(): array
    {
        return [
            'required', 'file', 'max:'.self::MAX_KILOBYTES,
            'extensions:'.implode(',', self::TYPES), 'mimes:'.implode(',', [...self::TYPES, 'zip']),
            function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value instanceof UploadedFile && ! self::contentsMatch($value)) {
                    $fail(__('groups.refused.file_contents'));
                }
            },
        ];
    }

    /** What a file's contents must be for each ending: a plain kind, or a zip holding the named part. */
    private const ZIP_PART = [
        'docx' => '[Content_Types].xml', 'xlsx' => '[Content_Types].xml', 'pptx' => '[Content_Types].xml',
        'odt' => 'mimetype', 'ods' => 'mimetype',
    ];

    /**
     * Is the file what its ending says? A PDF must be read as a PDF, text as text, and the office kinds as a zip that
     * holds the part such a file always has and no macro project. A zip renamed to .pdf, or a program renamed to .docx, fails.
     */
    public static function contentsMatch(UploadedFile $file): bool
    {
        $ending = Str::lower($file->getClientOriginalExtension());
        $found = Str::lower((string) $file->guessExtension());

        if ($ending === 'pdf') {
            return $found === 'pdf';
        }
        if ($ending === 'txt' || $ending === 'csv') {
            return in_array($found, ['txt', 'csv'], true);
        }
        // The type library names an office file a zip or by its own kind, depending on its version.
        if (! isset(self::ZIP_PART[$ending]) || ! in_array($found, ['zip', ...array_keys(self::ZIP_PART)], true)) {
            return false;
        }
        if (! class_exists(\ZipArchive::class)) {
            return true;
        }
        $zip = new \ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            return false;
        }
        try {
            if ($zip->locateName(self::ZIP_PART[$ending]) === false) {
                return false;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (preg_match('/vbaProject\.bin$|\.(exe|dll|js|vbs|bat|cmd|scr)$/i', (string) $zip->getNameIndex($i))) {
                    return false;
                }
            }
        } finally {
            $zip->close();
        }

        return true;
    }

    public static function add(CommunityGroup $group, User $by, UploadedFile $file): GroupFile
    {
        $key = Str::lower(Str::random(24));
        Storage::disk('local')->putFileAs("groups/{$group->id}/files", $file, $key);

        return GroupFile::create([
            'uuid' => (string) Str::uuid(),
            'community_group_id' => $group->id,
            'uploaded_by' => $by->id,
            'name' => self::name($file->getClientOriginalName()),
            'key' => $key,
            'bytes' => $file->getSize(),
        ]);
    }

    public static function path(GroupFile $file): string
    {
        return "groups/{$file->community_group_id}/files/{$file->key}";
    }

    /** Its uploader, and whoever runs the group. */
    public static function mayRemove(CommunityGroup $group, User $user, GroupFile $file): bool
    {
        return Conversations::mayPost($group, null, $user)
            && ($file->uploaded_by === $user->id || GroupRules::for($group, $user)->editsSettings());
    }

    public static function remove(CommunityGroup $group, GroupFile $file, User $actor): void
    {
        Storage::disk('local')->delete(self::path($file));
        if ($file->uploaded_by !== $actor->id) {
            ModerationLog::record('file_removed', $group, $actor, $file->uploaded_by, $file->name);
        }
        $file->delete();
    }

    /** The name without folders or control characters, short enough to keep its ending. */
    private static function name(string $given): string
    {
        $name = trim(preg_replace('/[\p{C}\/\\\\"]+/u', ' ', $given) ?? '') ?: 'file';
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));

        return mb_strlen($name) <= 150 ? $name : mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 140).'.'.$extension;
    }
}
