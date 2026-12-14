<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person asking for a decision about them to be looked at again. */
class GroupAppeal extends Model
{
    public const STATUSES = ['open', 'upheld', 'overturned'];

    protected $fillable = ['community_group_id', 'user_id', 'moderation_log_id', 'body', 'status', 'decided_by', 'decided_at', 'note'];

    protected $casts = ['decided_at' => 'datetime'];

    protected $attributes = ['status' => 'open'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The decision appealed against. */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(ModerationLog::class, 'moderation_log_id');
    }
}
