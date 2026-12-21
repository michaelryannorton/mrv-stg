<?php

namespace App\Support\Listings;

use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\User;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds, orders and removes the pictures on a listed place's page. Files go through the same store as page pictures. */
class ListingPictures
{
    public function __construct(private MediaStore $store) {}

    /**
     * @param  array<string, mixed>  $details  the columns other than the file and the listing
     */
    public function addUpload(Listing $listing, UploadedFile $file, array $details, User $user): ListingPicture
    {
        try {
            $media = $this->store->add($file, $user);
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }

        return $this->attach($listing, $media->id, $details, $user->id);
    }

    /**
     * A picture that is a file already (the ones kept in the project). It is added again only when the research's
     * picture id is not on the listing yet.
     *
     * @param  array<string, mixed>  $details
     */
    public function addFile(Listing $listing, string $path, string $name, array $details): ?ListingPicture
    {
        if (isset($details['asset_id']) && $listing->pictures()->where('asset_id', $details['asset_id'])->exists()) {
            return null;
        }

        return $this->attach($listing, $this->store->addFile($path, $name)->id, $details, null);
    }

    /** Puts the picture first, makes it the card's picture, and keeps the others in their order. */
    public function makeMain(ListingPicture $picture): void
    {
        $others = ListingPicture::where('listing_id', $picture->listing_id)->whereKeyNot($picture->id)
            ->orderBy('position')->orderBy('id')->get();

        DB::transaction(function () use ($picture, $others) {
            foreach ([$picture, ...$others] as $position => $each) {
                $each->update(['position' => $position, 'is_main' => $each->is($picture)]);
            }
        });
    }

    /** Moves the picture one place earlier or later among the listing's pictures. */
    public function move(ListingPicture $picture, string $direction): void
    {
        $all = ListingPicture::where('listing_id', $picture->listing_id)->orderBy('position')->orderBy('id')->get()->values();
        $at = $all->search(fn (ListingPicture $each) => $each->is($picture));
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

    /** Removes the picture, and its files unless something else uses them. */
    public function remove(ListingPicture $picture): void
    {
        $media = $picture->media;
        $wasMain = $picture->is_main;
        $listing = $picture->listing_id;
        $picture->delete();

        if ($media && $this->store->usedBy($media) === []) {
            $this->store->delete($media);
        }
        // A museum with no card picture is better with the next one of a card kind than with none.
        if ($wasMain) {
            ListingPicture::where('listing_id', $listing)->whereIn('kind', ListingPicture::CARD_KINDS)
                ->orderBy('position')->orderBy('id')->first()?->update(['is_main' => true]);
        }
    }

    /** @param  array<string, mixed>  $details */
    private function attach(Listing $listing, int $mediaId, array $details, ?int $userId): ListingPicture
    {
        $position = (int) ListingPicture::where('listing_id', $listing->id)->max('position') + 1;
        $hasMain = ListingPicture::where('listing_id', $listing->id)->where('is_main', true)->exists();

        return ListingPicture::create([
            ...$details,
            'listing_id' => $listing->id,
            'media_id' => $mediaId,
            'position' => $details['position'] ?? $position,
            'is_main' => $details['is_main'] ?? (! $hasMain && in_array($details['kind'] ?? 'venue', ListingPicture::CARD_KINDS, true)),
            'added_by' => $userId,
        ]);
    }
}
