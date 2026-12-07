<?php

namespace App\Services;

use App\Models\ArtPicture;
use App\Models\User;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds and removes the pictures on art pages. Uploads go through the same store as the page pictures. */
class ArtPictures
{
    public function __construct(private MediaStore $store) {}

    /** @param  array<string, mixed>  $details  the columns other than the file itself */
    public function add(array $details, ?UploadedFile $file, User $user): ArtPicture
    {
        if ($file) {
            try {
                $details['media_id'] = $this->store->add($file, $user)->id;
            } catch (ContentException $e) {
                throw ValidationException::withMessages(['picture' => $e->getMessage()]);
            }
            $details['url'] = '';
        }

        $details['added_by'] = $user->id;
        $details['position'] = (int) ArtPicture::where('artwork_id', $details['artwork_id'] ?? null)
            ->where('artist_id', $details['artist_id'] ?? null)
            ->max('position') + 1;

        return ArtPicture::create($details);
    }

    /** Puts the picture first among those of the same artwork or artist, keeping the others in their order. */
    public function makeMain(ArtPicture $picture): void
    {
        $others = ArtPicture::where('artwork_id', $picture->artwork_id)
            ->where('artist_id', $picture->artist_id)
            ->whereKeyNot($picture->id)
            ->orderBy('position')->orderBy('id')
            ->get();

        DB::transaction(function () use ($picture, $others) {
            foreach ([$picture, ...$others] as $position => $each) {
                $each->update(['position' => $position]);
            }
        });
    }

    /** Removes the picture, and its uploaded files unless something else uses them. */
    public function remove(ArtPicture $picture): void
    {
        $media = $picture->media;
        $picture->delete();

        if ($media && $this->store->usedBy($media) === []) {
            $this->store->delete($media);
        }
    }
}
