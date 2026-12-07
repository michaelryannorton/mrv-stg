<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One public artwork. */
class Artwork extends Model
{
    public const TYPES = ['Mural', 'Sculpture', 'Installation', 'Memorial', 'Sign / marker', 'Painted infrastructure'];

    /** Status => what a visitor reads. No words when the piece is there as far as we know. */
    public const STATUSES = [
        'current' => '',
        'unchecked' => 'Not recently checked',
        'planned' => 'Planned; not confirmed installed',
        'uncertain' => 'May no longer be there',
        'removed' => 'No longer there',
    ];

    public const PRECISIONS = ['recorded', 'address', 'approximate'];

    protected $fillable = [
        'code', 'title', 'type', 'subtype', 'town', 'venue', 'address', 'latitude', 'longitude', 'precision', 'status', 'access',
        'access_notes', 'setting', 'year', 'materials', 'dimensions', 'description', 'themes', 'credit', 'program', 'commissioned_by',
        'hosted_by', 'funded_by', 'route66', 'sources', 'is_hidden', 'is_withheld',
    ];

    protected $casts = [
        'themes' => 'array', 'sources' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'route66' => 'boolean',
        'is_hidden' => 'boolean', 'is_withheld' => 'boolean',
    ];

    public function artists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class)->withPivot('position')->orderByPivot('position');
    }

    public function pictures(): HasMany
    {
        return $this->hasMany(ArtPicture::class)->orderBy('position')->orderBy('id');
    }
}
