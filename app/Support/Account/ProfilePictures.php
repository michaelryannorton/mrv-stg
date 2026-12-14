<?php

namespace App\Support\Account;

use App\Models\Report;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Content\MediaStore;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A person's picture, drawn again by MediaStore (so no camera or location data is kept) and stored on the public disk
 * under an unguessable name. A picture that a report holds a copy of is kept when the person replaces or removes it.
 */
class ProfilePictures
{
    public function __construct(private MediaStore $media) {}

    public function replace(UserProfile $profile, string $path): void
    {
        ['files' => $files] = $this->media->redraw($path);
        // One size is enough for a picture shown small.
        $width = min(array_keys($files));

        $key = Str::lower(Str::random(24));
        Storage::disk('public')->put("profiles/{$key}/{$width}.webp", $files[$width]);

        $old = $profile->picture_key;
        $profile->fill(['picture_key' => $key, 'picture_widths' => [$width]])->save();
        $this->discard($old);
    }

    public function remove(UserProfile $profile): void
    {
        $old = $profile->picture_key;
        $profile->fill(['picture_key' => null, 'picture_widths' => null])->save();
        $this->discard($old);
    }

    public static function url(User $user): ?string
    {
        return $user->profile?->pictureUrl();
    }

    private function discard(?string $key): void
    {
        if ($key && ! Report::where('snapshot->picture', 'like', "%{$key}%")->exists()) {
            Storage::disk('public')->deleteDirectory("profiles/{$key}");
        }
    }
}
