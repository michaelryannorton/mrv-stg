<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An artist or group with a public page. */
class Artist extends Model
{
    protected $fillable = ['code', 'name', 'is_group', 'role', 'based_in', 'website', 'links', 'bio', 'is_memorial', 'is_hidden', 'is_withheld', 'internal_notes'];

    protected $casts = ['links' => 'array', 'is_group' => 'boolean', 'is_memorial' => 'boolean', 'is_hidden' => 'boolean', 'is_withheld' => 'boolean'];

    public function artworks(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class)->withPivot('position')->orderBy('artworks.id');
    }

    /** Pictures of the artist themselves (not of a particular artwork). */
    public function pictures(): HasMany
    {
        return $this->hasMany(ArtPicture::class)->whereNull('artwork_id')->orderBy('position')->orderBy('id');
    }

    public function shows(): BelongsToMany
    {
        return $this->belongsToMany(ArtShow::class, 'art_show_artist');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ArtistChange::class)->latest('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
