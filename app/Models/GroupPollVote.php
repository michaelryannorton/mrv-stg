<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupPollVote extends Model
{
    protected $fillable = ['group_poll_option_id', 'user_id'];
}
