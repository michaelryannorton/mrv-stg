<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo in a group's album. Read and written only through App\Support\Groups\Photos. */
class GroupPhoto extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'event_id', 'author_id', 'key', 'width', 'height', 'caption', 'held_at', 'held_reason', 'removed_at'];

    protected $casts = ['held_at' => 'datetime', 'removed_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
