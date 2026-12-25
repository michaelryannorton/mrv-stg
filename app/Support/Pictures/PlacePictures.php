<?php

namespace App\Support\Pictures;

use App\Models\PlacePicture;
use App\Models\User;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds, orders and removes the pictures on the page of an outdoor place, a gallery or a market. Files go through the same store as page pictures. */
class PlacePictures
{
    public function __construct(private MediaStore $store) {}

    /** The morph name of a record (outing, gallery or market). */
    public static function typeOf(Model $record): string
    {
        return $record->getMorphClass();
    }

    /** @param array<string, mixed> $details the columns other than the file and the record */
    public function addUpload(Model $record, UploadedFile $file, array $details, User $user): PlacePicture
    {
        try {
            $media = $this->store->add($file, $user);
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }

        return $this->attach($record, $media->id, $details, $user->id);
    }

    /**
     * A picture that is a file already (the ones kept in the project). It is added again only when the research's
     * picture id is not on the record yet.
     *
     * @param  array<string, mixed>  $details
     */
    public function addFile(Model $record, string $path, string $name, array $details): ?PlacePicture
    {
        if (isset($details['asset_id']) && $record->pictures()->where('asset_id', $details['asset_id'])->exists()) {
            return null;
        }

        return $this->attach($record, $this->store->addFile($path, $name)->id, $details, null);
    }

    /** Puts the picture first, makes it the card's picture, and keeps the others in their order. */
    public function makeMain(PlacePicture $picture): void
    {
        $others = $this->siblings($picture)->whereKeyNot($picture->id)->orderBy('position')->orderBy('id')->get();

        DB::transaction(function () use ($picture, $others) {
            foreach ([$picture, ...$others] as $position => $each) {
                $each->update(['position' => $position, 'is_main' => $each->is($picture)]);
            }
        });
    }

    public function move(PlacePicture $picture, string $direction): void
    {
        $all = $this->siblings($picture)->orderBy('position')->orderBy('id')->get()->values();
        $at = $all->search(fn (PlacePicture $each) => $each->is($picture));
        $to = $direction === 'up' ? $at - 1 : $at + 1;
        if ($at === false || $to < 0 || $to >= $all->count()) {
            return;
        }
        $order = $all->all();
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        DB::transaction(function () use ($order) {
            foreach ($order as $position => $each) {
                $each->update(['position' => $position]);
            }
        });
    }

    /** Removes the picture, and its file unless something else uses it. */
    public function remove(PlacePicture $picture): void
    {
        $media = $picture->media;
        $wasMain = $picture->is_main;
        $type = $picture->pictureable_type;
        $siblings = $this->siblings($picture);
        $picture->delete();

        if ($media && $this->store->usedBy($media) === []) {
            $this->store->delete($media);
        }
        if ($wasMain) {
            $siblings->whereIn('kind', PlacePicture::CARD_KINDS[$type] ?? [])->orderBy('position')->orderBy('id')->first()?->update(['is_main' => true]);
        }
    }

    private function siblings(PlacePicture $picture)
    {
        return PlacePicture::where('pictureable_type', $picture->pictureable_type)->where('pictureable_id', $picture->pictureable_id);
    }

    /** @param array<string, mixed> $details */
    private function attach(Model $record, int $mediaId, array $details, ?int $userId): PlacePicture
    {
        $type = self::typeOf($record);
        $position = (int) $record->pictures()->max('position') + 1;
        $hasMain = $record->pictures()->where('is_main', true)->exists();
        $kind = $details['kind'] ?? PlacePicture::defaultKind($type);

        return PlacePicture::create([
            ...$details,
            'pictureable_type' => $type,
            'pictureable_id' => $record->getKey(),
            'media_id' => $mediaId,
            'kind' => $kind,
            'position' => $details['position'] ?? $position,
            'is_main' => $details['is_main'] ?? (! $hasMain && in_array($kind, PlacePicture::CARD_KINDS[$type] ?? [], true)),
            'added_by' => $userId,
        ]);
    }
}
