<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an organization's manager did to an event: created, edited, withdrew, put back, or took the feed's value
 * for a field. Administrators read it on the event editor. Not shown to the public.
 */
class EventEditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'event_edit_log';

    protected $fillable = ['event_id', 'user_id', 'organization_id', 'action', 'changed_fields'];

    protected function casts(): array
    {
        return ['changed_fields' => 'array'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withoutGlobalScopes();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
