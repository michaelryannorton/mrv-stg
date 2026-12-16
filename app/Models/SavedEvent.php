<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An event a member kept in a list of their own. */
class SavedEvent extends Model
{
    protected $fillable = ['user_id', 'event_id'];
}
