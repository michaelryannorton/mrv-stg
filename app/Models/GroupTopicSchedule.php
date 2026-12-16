<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A topic written ahead of time, posted by the site at its time and then, if it repeats, again. */
class GroupTopicSchedule extends Model
{
    protected $fillable = ['community_group_id', 'author_id', 'title', 'body', 'tag', 'frequency', 'next_at', 'ends_on', 'last_posted_at', 'active'];

    protected $casts = ['next_at' => 'datetime', 'ends_on' => 'date', 'last_posted_at' => 'datetime', 'active' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
