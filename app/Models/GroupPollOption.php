<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One choice in a topic's poll. */
class GroupPollOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['group_topic_id', 'label', 'on_date', 'at_time', 'position'];

    protected $casts = ['on_date' => 'date'];

    public function votes(): HasMany
    {
        return $this->hasMany(GroupPollVote::class);
    }
}
