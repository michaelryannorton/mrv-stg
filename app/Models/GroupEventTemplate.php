<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An event's details saved under a name, without a date. */
class GroupEventTemplate extends Model
{
    protected $fillable = ['community_group_id', 'name', 'details', 'created_by'];

    protected $casts = ['details' => 'array'];
}
