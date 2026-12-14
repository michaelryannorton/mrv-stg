<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Services\Content\MediaStore;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A group's cover picture, drawn again by MediaStore (so no camera or location data is kept) and stored apart
 * from the media library that editors manage. The files are on the public disk under an unguessable name.
 */
class GroupPictures
{
    public function __construct(private MediaStore $media) {}

    /** Replaces the group's picture with the file at this path. */
    public function replace(CommunityGroup $group, string $path): void
    {
        ['files' => $files] = $this->media->redraw($path);

        $key = Str::lower(Str::random(24));
        foreach ($files as $width => $contents) {
            Storage::disk('public')->put("groups/{$key}/{$width}.webp", $contents);
        }

        $old = $group->picture_key;
        $group->update(['picture_key' => $key, 'picture_widths' => array_keys($files)]);
        if ($old) {
            Storage::disk('public')->deleteDirectory("groups/{$old}");
        }
    }

    /** @return array{src: string, srcSet: string}|null */
    public static function sources(CommunityGroup $group): ?array
    {
        if (! $group->picture_key || ! $group->picture_widths) {
            return null;
        }

        $url = fn (int $width) => "/storage/groups/{$group->picture_key}/{$width}.webp";

        return [
            'src' => $url(max($group->picture_widths)),
            'srcSet' => collect($group->picture_widths)->map(fn (int $w) => $url($w)." {$w}w")->implode(', '),
        ];
    }
}
