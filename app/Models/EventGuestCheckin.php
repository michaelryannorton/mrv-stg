<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** That one of the guests a member named came to an event. */
class EventGuestCheckin extends Model
{
    protected $fillable = ['event_id', 'user_id', 'position', 'checked_by'];
}
