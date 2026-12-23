<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That a person was at an event, and who recorded it. */
class EventCheckin extends Model
{
    protected $fillable = ['event_id', 'user_id', 'checked_by', 'used_code'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
