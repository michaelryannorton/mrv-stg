<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One event's attendance, noted once after it. Read only by administrators: see App\Support\Groups\AttendanceNotes. */
class EventAttendanceNote extends Model
{
    protected $fillable = ['event_id', 'noted_by', 'others_came'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withoutGlobalScopes();
    }

    public function marks(): HasMany
    {
        return $this->hasMany(EventAttendanceMark::class, 'event_id', 'event_id');
    }
}
