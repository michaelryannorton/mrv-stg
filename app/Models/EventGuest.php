<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person a leader or host added to an event's list by name: someone with no account, or someone who came to the door. */
class EventGuest extends Model
{
    protected $fillable = ['event_id', 'name', 'walk_in', 'added_by', 'checked_in_at', 'checked_by', 'admission'];

    protected $casts = ['walk_in' => 'boolean', 'checked_in_at' => 'datetime'];
}
