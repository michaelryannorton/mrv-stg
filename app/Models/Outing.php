<?php

namespace App\Models;

use App\Models\Concerns\HasPlacePictures;
use App\Models\Concerns\ReviewedRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A place or activity outdoors (a park, trail, lake, campground, program). Public pages read it only through App\Support\Outdoors\OutingDirectory. */
class Outing extends Model
{
    use HasPlacePictures;
    use ReviewedRecord;

    protected $fillable = [
        'source_id', 'slug', 'name', 'locality', 'region', 'reach', 'kind', 'activities', 'access', 'summary', 'research_note', 'access_note',
        'miles', 'distance_basis', 'effort', 'gain_ft', 'parent_id', 'related', 'map_search', 'location_hint', 'cost_note', 'how_to_participate',
        'access_detail', 'sources', 'needs_check', 'checked_on', 'latitude', 'longitude', 'internal_notes', 'is_hidden', 'updated_by',
        'confirmed_on', 'confirmed_method', 'confirmed_by',
    ];

    protected $casts = [
        'activities' => 'array', 'related' => 'array', 'sources' => 'array', 'miles' => 'float', 'gain_ft' => 'integer',
        'latitude' => 'float', 'longitude' => 'float', 'needs_check' => 'boolean', 'checked_on' => 'date:Y-m-d', 'is_hidden' => 'boolean', 'confirmed_on' => 'date:Y-m-d',
    ];

    public static function pictureParentRelation(): ?string
    {
        return 'parent';
    }

    /** A place on hold is never shown, so it needs no picture. */
    public static function exemptFromPicture(Builder $query): void
    {
        $query->where('access', 'hold');
    }

    public function needsPicture(): bool
    {
        return $this->access !== 'hold';
    }

    /** @return BelongsTo<Outing, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Outing, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }
}
