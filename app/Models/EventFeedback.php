<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Models\Scopes\ScreenedPosts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one person said about an event afterwards, to those who run it. */
class EventFeedback extends Model
{
    use HasUuid;

    protected $table = 'event_feedback';

    protected $fillable = ['uuid', 'event_id', 'user_id', 'rating', 'comment', 'anonymous', 'removed_at', 'screened_at'];

    protected $casts = ['rating' => 'integer', 'anonymous' => 'boolean', 'removed_at' => 'datetime', 'screened_at' => 'datetime'];

    protected static function booted(): void
    {
        // Held by the site for its contact details (see App\Support\Safety\ContentHolds): shown to its writer only.
        static::addGlobalScope(new ScreenedPosts('user_id'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
