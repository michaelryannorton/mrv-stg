<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That someone downloaded a list with people's details in it. */
class GroupExportLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['community_group_id', 'event_id', 'user_id', 'kind', 'rows'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
