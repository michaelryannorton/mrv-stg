<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person asked to host an event, or named to check people in at it. */
class EventHost extends Model
{
    public const ROLES = ['host', 'helper'];

    protected $fillable = ['event_id', 'group_series_id', 'user_id', 'invited_by', 'role', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
