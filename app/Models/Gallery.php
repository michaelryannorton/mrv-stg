<?php

namespace App\Models;

use App\Models\Concerns\ReviewedRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An art gallery, a gallery-adjacent place or an art group or program. Public pages read it only through App\Support\Galleries\GalleryDirectory. */
class Gallery extends Model
{
    use ReviewedRecord;

    protected $fillable = [
        'source_id', 'slug', 'name', 'city', 'area', 'kind', 'state', 'venue_type', 'location', 'hours_note', 'visit', 'focus', 'summary',
        'phone', 'email', 'show_contact', 'sources', 'checked_on', 'parent_id', 'relationship', 'elsewhere_kind', 'elsewhere_slug',
        'editorial_note', 'verification_note', 'needs_check', 'latitude', 'longitude', 'internal_notes', 'is_hidden', 'updated_by',
        'confirmed_on', 'confirmed_method', 'confirmed_by',
    ];

    protected $casts = [
        'sources' => 'array', 'show_contact' => 'boolean', 'needs_check' => 'boolean', 'latitude' => 'float', 'longitude' => 'float',
        'checked_on' => 'date:Y-m-d', 'is_hidden' => 'boolean', 'confirmed_on' => 'date:Y-m-d',
    ];

    /** @return BelongsTo<Gallery, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Gallery, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }
}
