<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question a person outside a group sent its organizers, and the one answer to it. */
class GroupQuestion extends Model
{
    protected $fillable = ['community_group_id', 'user_id', 'event_id', 'body', 'reply', 'replied_by', 'replied_at'];

    protected $casts = ['replied_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withoutGlobalScope(Event::PUBLIC_ONLY);
    }
}
