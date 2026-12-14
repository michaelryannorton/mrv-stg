<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** When one person last opened one conversation. */
class GroupTopicRead extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'group_topic_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];
}
