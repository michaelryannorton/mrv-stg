<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GroupGuide extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'updated_by', 'title', 'body'];
}
