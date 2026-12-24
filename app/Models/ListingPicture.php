<?php

namespace App\Models;

use App\Models\Concerns\HasPictureRights;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A picture on a listed place's page: a file in the picture library with its credit, license and what it shows. */
class ListingPicture extends Model
{
    use HasPictureRights;

    /** What a picture shows; a page labels the last two so they are never read as the place itself. */
    public const KINDS = [
        'venue' => 'The museum',
        'site' => 'The site it shares',
        'inside' => 'Inside and collections',
        'area' => 'The area',
        'history' => 'Historic photograph',
    ];

    /** The kinds that may be a card's picture. */
    public const CARD_KINDS = ['venue', 'site', 'inside'];

    protected $fillable = [
        'listing_id', 'media_id', 'kind', 'caption', 'alt', 'creator', 'provider', 'license', 'license_url', 'source_url',
        'asset_id', 'is_main', 'approved', 'position', 'added_by',
    ];

    protected $casts = ['is_main' => 'boolean', 'approved' => 'boolean', 'position' => 'integer'];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
