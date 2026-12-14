<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member asked to a group event, or to every date of a repeating one. */
class EventInvite extends Model
{
    protected $fillable = ['event_id', 'group_series_id', 'user_id', 'invited_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
