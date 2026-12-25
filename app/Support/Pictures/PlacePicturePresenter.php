<?php

namespace App\Support\Pictures;

use App\Models\PlacePicture;
use App\Support\ExternalUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the public pages of outdoor places, galleries and markets are sent about pictures. A picture is sent only when it is ticked
 * and Cleared and not expired; while the site is private, staff previews also see the others (as for museum and art pictures).
 * A part with no picture of its own shows its parent's, and says so.
 */
final class PlacePicturePresenter
{
    /** The most pictures a page shows. */
    public const MAX = 6;

    /** Labels for the kinds that must never read as the place itself. */
    private const LABELS = [
        'outing' => ['area' => 'The area around it, not the place itself', 'history' => 'A historic photograph, not the place as it is now'],
        'gallery' => ['area' => 'The area around it, not the gallery itself', 'work' => 'A work of art, not the gallery'],
        'market' => [],
    ];

    public static function isPrivate(): bool
    {
        return (bool) config('app.invite_only') || app()->environment('local');
    }

    /** Once the site is open, only a record that satisfies the picture rule (or is exempt from it) is listed. @param Builder<Model> $query */
    public static function listed(Builder $query): Builder
    {
        return self::isPrivate() ? $query : $query->meetingPictureRule();
    }

    public static function mayShow(PlacePicture $p): bool
    {
        return $p->media !== null && ($p->isShown() || self::isPrivate());
    }

    /** The picture on a card: the record's own, else its parent's with a label saying whose it is. @return array<string, mixed>|null */
    public static function card(Model $record): ?array
    {
        $own = self::own($record);
        if ($own !== []) {
            $main = collect($own)->first(fn (PlacePicture $p) => $p->is_main) ?? collect($own)->first(fn (PlacePicture $p) => in_array($p->kind, PlacePicture::CARD_KINDS[$record->getMorphClass()] ?? [], true));

            return $main ? self::row($main, $record->getMorphClass()) : null;
        }

        return self::parentsCard($record);
    }

    /** The pictures of a page: the main one first, then the rest in their order. @return list<array<string, mixed>> */
    public static function page(Model $record): array
    {
        $own = collect(self::own($record))->sortBy(fn (PlacePicture $p) => $p->is_main ? 0 : 1)->values();
        if ($own->isEmpty()) {
            $parent = self::parentsCard($record);

            return $parent ? [$parent] : [];
        }

        return $own->take(self::MAX)->map(fn (PlacePicture $p) => self::row($p, $record->getMorphClass()))->all();
    }

    /** @return list<PlacePicture> */
    private static function own(Model $record): array
    {
        return $record->pictures->filter(fn (PlacePicture $p) => self::mayShow($p))->values()->all();
    }

    /** @return array<string, mixed>|null */
    private static function parentsCard(Model $record): ?array
    {
        $relation = method_exists($record, 'pictureParentRelation') ? $record::pictureParentRelation() : null;
        $parent = $relation === null ? null : $record->{$relation};
        if (! $parent instanceof Model) {
            return null;
        }
        $picture = self::card($parent);

        return $picture === null ? null : [...$picture, 'label' => 'A picture of '.$parent->name.', which this is part of'];
    }

    /** @return array<string, mixed> */
    private static function row(PlacePicture $p, string $type): array
    {
        $media = $p->media;

        return [
            'src' => $media->url(),
            'src_set' => $media->srcSet(),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $p->alt !== '' ? $p->alt : $p->caption,
            'caption' => $p->caption,
            'label' => self::LABELS[$type][$p->kind] ?? null,
            'creator' => $p->creator,
            'provider' => $p->provider,
            'license' => $p->license,
            'license_url' => ExternalUrl::web($p->license_url),
            'source_url' => ExternalUrl::web($p->source_url),
        ];
    }
}
