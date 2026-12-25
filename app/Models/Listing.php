<?php

namespace App\Models;

use App\Models\Concerns\RequiresPicture;
use App\Models\Concerns\ReviewedRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A place listed as a card in a collection (museums first). Public pages read it only through App\Support\Listings\ListingDirectory. */
class Listing extends Model
{
    use RequiresPicture;
    use ReviewedRecord;

    public const MUSEUMS = 'museums';

    protected $fillable = [
        'collection', 'slug', 'source_id', 'name', 'community', 'category', 'topic', 'summary', 'highlights', 'street_address',
        'operator', 'alternate_names', 'visit_mode', 'hours', 'admission_kind', 'adult_usd', 'admission', 'phone', 'email',
        'visit_notes', 'extras', 'needs_check', 'checked_on', 'sources', 'latitude', 'longitude', 'coordinate_source', 'internal_notes', 'research',
        'is_hidden', 'updated_by',
    ];

    protected $casts = [
        'alternate_names' => 'array', 'admission' => 'array', 'extras' => 'array', 'sources' => 'array', 'research' => 'array',
        'adult_usd' => 'float', 'latitude' => 'float', 'longitude' => 'float', 'needs_check' => 'boolean',
        'checked_on' => 'date:Y-m-d', 'is_hidden' => 'boolean',
    ];

    /** @return HasMany<ListingPicture, $this> in the order a page shows them */
    public function pictures(): HasMany
    {
        return $this->hasMany(ListingPicture::class)->orderBy('position')->orderBy('id');
    }
}
