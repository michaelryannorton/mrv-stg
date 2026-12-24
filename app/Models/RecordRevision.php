<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a record's history: who did what, when, and the fields that changed. Written only by App\Support\Collections\Revisions. */
class RecordRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['collection', 'record_id', 'user_id', 'action', 'changes', 'note', 'batch_id'];

    protected $casts = ['changes' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
