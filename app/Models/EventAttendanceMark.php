<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether one person who said Going came, as noted afterwards. Read only by administrators. */
class EventAttendanceMark extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['event_id', 'user_id', 'came'];

    protected $casts = ['came' => 'boolean'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
