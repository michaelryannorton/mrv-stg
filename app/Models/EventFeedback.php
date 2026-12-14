<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one person said about an event afterwards, to those who run it. */
class EventFeedback extends Model
{
    use HasUuid;

    protected $table = 'event_feedback';

    protected $fillable = ['uuid', 'event_id', 'user_id', 'rating', 'comment', 'anonymous', 'removed_at'];

    protected $casts = ['rating' => 'integer', 'anonymous' => 'boolean', 'removed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
