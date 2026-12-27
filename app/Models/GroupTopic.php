<?php

namespace App\Models;

use App\Models\Scopes\ScreenedPosts;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A conversation's first post. Read and written only through App\Support\Groups\Conversations. */
#[ScopedBy([ScreenedPosts::class])]
class GroupTopic extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'event_id', 'author_id', 'title', 'body', 'pinned_at', 'closed_at', 'removed_at', 'held_at', 'held_reason', 'screened_at', 'last_post_at', 'poll_kind', 'poll_multiple', 'poll_closed_at', 'tag', 'anonymous', 'archived_at'];

    protected $casts = ['pinned_at' => 'datetime', 'closed_at' => 'datetime', 'removed_at' => 'datetime', 'held_at' => 'datetime', 'screened_at' => 'datetime', 'last_post_at' => 'datetime', 'poll_multiple' => 'boolean', 'poll_closed_at' => 'datetime', 'anonymous' => 'boolean', 'archived_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(GroupReply::class);
    }

    public function pollOptions(): HasMany
    {
        return $this->hasMany(GroupPollOption::class)->orderBy('position');
    }
}
