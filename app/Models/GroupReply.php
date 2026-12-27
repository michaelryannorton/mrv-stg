<?php

namespace App\Models;

use App\Models\Scopes\ScreenedPosts;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ScopedBy([ScreenedPosts::class])]
class GroupReply extends Model
{
    protected $fillable = ['group_topic_id', 'author_id', 'body', 'removed_at', 'held_at', 'held_reason', 'screened_at', 'anonymous'];

    protected $casts = ['removed_at' => 'datetime', 'held_at' => 'datetime', 'screened_at' => 'datetime', 'anonymous' => 'boolean'];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(GroupTopic::class, 'group_topic_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
