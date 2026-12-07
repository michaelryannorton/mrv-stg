<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an artist asked to change on their page, until someone approves or declines it. */
class ArtistChange extends Model
{
    /** The parts of an artist page that the artist may propose a change to. */
    public const FIELDS = ['name', 'role', 'based_in', 'website', 'links', 'bio'];

    protected $fillable = ['artist_id', 'user_id', 'changes', 'status', 'note', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['changes' => 'array', 'reviewed_at' => 'datetime'];

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
