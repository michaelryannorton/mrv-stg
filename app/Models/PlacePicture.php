<?php

namespace App\Models;

use App\Models\Concerns\HasPictureRights;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A picture on the page of an outdoor place, an art gallery or a farmers market: a file in the picture library with its credit, license and rights. */
class PlacePicture extends Model
{
    use HasPictureRights;

    /** What a picture shows, for each type of record; a page labels the kinds that are not the place itself. @var array<string, array<string, string>> */
    public const KINDS = [
        'outing' => [
            'place' => 'The place',
            'trailhead' => 'The trailhead or entrance',
            'view' => 'A view from it',
            'activity' => 'The activity',
            'area' => 'The area (not the place itself)',
            'history' => 'A historic photograph',
        ],
        'gallery' => [
            'venue' => 'The gallery (its building)',
            'inside' => 'Inside',
            'work' => 'A work of art',
            'area' => 'The area (not the gallery itself)',
        ],
        'market' => [
            'market' => 'The market',
            'stalls' => 'Stalls or produce',
            'setting' => 'The setting',
        ],
    ];

    /** The kinds that may be a card's picture. @var array<string, list<string>> */
    public const CARD_KINDS = [
        'outing' => ['place', 'trailhead', 'view', 'activity'],
        'gallery' => ['venue', 'inside', 'work'],
        'market' => ['market', 'stalls', 'setting'],
    ];

    /** The kind a picture of this type of record has when none is chosen. */
    public static function defaultKind(string $type): string
    {
        return array_key_first(self::KINDS[$type]);
    }

    protected $fillable = [
        'pictureable_type', 'pictureable_id', 'media_id', 'kind', 'caption', 'alt', 'creator', 'provider', 'license', 'license_url', 'source_url',
        'asset_id', 'is_main', 'approved', 'position', 'added_by', 'rights_given_by', 'rights_given_at', 'rights_given_text',
    ];

    protected $casts = ['is_main' => 'boolean', 'approved' => 'boolean', 'position' => 'integer', 'rights_given_at' => 'datetime'];

    /** @return MorphTo<Model, $this> */
    public function pictureable(): MorphTo
    {
        return $this->morphTo();
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
