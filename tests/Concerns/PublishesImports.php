<?php

namespace Tests\Concerns;

use App\Models\Listing;
use App\Models\Media;
use App\Models\PlacePicture;
use Illuminate\Database\Eloquent\Model;

/**
 * An import adds records In progress and not shown (decision 2026-12-24). Tests of the public pages need the records the research file
 * said to show, so they make those Public the way an administrator would, one record at a time through the model.
 */
trait PublishesImports
{
    /** @param  class-string<Model>  $model */
    protected function publishImported(string $model): void
    {
        $model::query()->where('research_shown', true)->get()->each(fn (Model $record) => $record->update(['review_state' => 'public']));
    }

    /** A picture ticked for the page and Cleared, so a museum is listed once the site is open (an open site lists only a record with one). */
    protected function givePicture(Listing $listing): void
    {
        $media = Media::create(['key' => 'p'.$listing->id.'-'.uniqid(), 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1]);
        $listing->pictures()->create([
            'media_id' => $media->id, 'kind' => 'venue', 'alt' => 'a', 'creator' => 'Pat', 'license' => 'CC BY 4.0', 'approved' => true, 'is_main' => true,
            'rights_status' => 'cleared', 'rights_basis' => 'open_license',
        ]);
    }

    /** A picture ticked for the page and Cleared on an Outdoors, Art Galleries or Farmers Markets record. */
    protected function givePlacePicture(Model $record): void
    {
        $media = Media::create(['key' => 'q'.$record->getKey().'-'.uniqid(), 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1]);
        $record->pictures()->create([
            'media_id' => $media->id, 'kind' => PlacePicture::defaultKind($record->getMorphClass()), 'alt' => 'a', 'creator' => 'Pat', 'license' => 'CC BY 4.0',
            'approved' => true, 'is_main' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license',
        ]);
    }
}
