<?php

namespace App\Models\Concerns;

use App\Models\PlacePicture;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The pictures of an outdoor place, a gallery or a market, kept in place_pictures (morph name from AppServiceProvider). */
trait HasPlacePictures
{
    use RequiresPicture;

    protected static function bootHasPlacePictures(): void
    {
        // A database key cannot point at three tables, so the pictures go with their record here.
        static::deleting(function ($record) {
            $record->pictures()->delete();
        });
    }

    /** @return MorphMany<PlacePicture, $this> */
    public function pictures(): MorphMany
    {
        return $this->morphMany(PlacePicture::class, 'pictureable')->orderBy('position')->orderBy('id');
    }
}
