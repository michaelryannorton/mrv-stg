<?php

namespace App\Support\Collections;

use App\Models\Artwork;
use App\Models\HelpResource;
use App\Models\LeaderGuide;
use App\Support\Pictures\PlacePicturePresenter;
use Illuminate\Database\Eloquent\Model;

/**
 * The sentence in the Review panel that says whether visitors see a record. Public is not enough by itself: a draft guide, a provider nobody
 * has confirmed, a withheld artwork and a record with no picture it may show are on the pages only while the site is private
 * (LeaderGuides, HelpDirectory, ArtDirectory and PlacePicturePresenter apply that).
 */
final class Visibility
{
    public static function sentence(Model $record): string
    {
        $collection = Collections::forModel($record);
        if ($record->review_state !== 'public' || $record->is_hidden || $collection->blockers($record) !== []) {
            return 'Visitors cannot see it.';
        }

        $needs = self::needs($record);
        if ($needs === []) {
            return 'Visitors can see it.';
        }
        $needs = implode(' and ', $needs);

        return PlacePicturePresenter::isPrivate()
            ? "It is on the page only while the site is private. Once the site is open, visitors see it when {$needs}."
            : "Visitors cannot see it until {$needs}.";
    }

    /** What a Public record still needs before an open site shows it. @return list<string> */
    private static function needs(Model $record): array
    {
        if ($record instanceof LeaderGuide) {
            return $record->status === 'ready' ? [] : ['an editor has reviewed it'];
        }
        if ($record instanceof HelpResource) {
            return $record->status === 'ready' ? [] : ['it has been confirmed with the provider'];
        }

        return array_values(array_filter([
            $record instanceof Artwork && $record->is_withheld ? 'it is no longer withheld' : null,
            Collections::pictureNeeds($record) === [] ? null : 'it has a picture whose rights are cleared',
        ]));
    }
}
