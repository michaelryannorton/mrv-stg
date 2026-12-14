<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message a leader wrote: an announcement to the group, or one about an event. */
class GroupMessage extends Model
{
    protected $fillable = ['community_group_id', 'event_id', 'author_id', 'subject', 'body', 'removed_at'];

    protected $casts = ['removed_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
