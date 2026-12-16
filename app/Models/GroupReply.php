<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupReply extends Model
{
    protected $fillable = ['group_topic_id', 'author_id', 'body', 'removed_at', 'held_at', 'held_reason', 'anonymous'];

    protected $casts = ['removed_at' => 'datetime', 'held_at' => 'datetime', 'anonymous' => 'boolean'];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(GroupTopic::class, 'group_topic_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
