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
 * them, under a name of our own, and only ever downloaded. Nothing scans them.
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
        ];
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
