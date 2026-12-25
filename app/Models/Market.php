<?php

namespace App\Models;

use App\Models\Concerns\HasPlacePictures;
use App\Models\Concerns\ReviewedRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A farmers or community market. Public pages read it only through App\Support\Markets\MarketDirectory. */
class Market extends Model
{
    use HasPlacePictures;
    use ReviewedRecord;

    protected $fillable = [
        'slug', 'name', 'city', 'region', 'venue_name', 'address', 'latitude', 'longitude', 'description', 'why_visit',
        'location_notes', 'parking_notes', 'schedule_text', 'seasons', 'closed_dates', 'needs_check', 'check_note',
        'checked_on', 'products', 'programs', 'website', 'links', 'phone', 'email', 'operator_name', 'internal_notes',
        'sources', 'imported', 'is_hidden', 'updated_by',
    ];

    protected $casts = [
        'latitude' => 'float', 'longitude' => 'float', 'seasons' => 'array', 'closed_dates' => 'array',
        'needs_check' => 'boolean', 'checked_on' => 'date:Y-m-d', 'products' => 'array', 'programs' => 'array',
        'links' => 'array', 'sources' => 'array', 'imported' => 'array', 'is_hidden' => 'boolean',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(MarketAssignment::class);
    }
}
