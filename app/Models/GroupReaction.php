<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupReaction extends Model
{
    protected $fillable = ['group_topic_id', 'group_reply_id', 'user_id', 'kind'];
}
