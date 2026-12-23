<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email to one person, about an event, a reply, a leader's message or their welcome to a group, waiting or done. */
class GroupNotice extends Model
{
    protected $fillable = ['event_id', 'group_message_id', 'group_topic_id', 'community_group_id', 'group_application_id', 'user_id', 'kind', 'note', 'about_start', 'attempts', 'retry_at', 'outcome', 'done_at', 'in_digest'];

    protected $casts = ['about_start' => 'datetime', 'retry_at' => 'datetime', 'done_at' => 'datetime', 'attempts' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
