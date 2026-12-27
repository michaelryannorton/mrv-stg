<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person was refused a post in a group for posting too often. See App\Support\Safety\LimitHits. */
class PostingLimitHit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'community_group_id', 'kind'];
}
