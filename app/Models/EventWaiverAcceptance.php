<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** That a person accepted a waiver's text, kept as it read when they did. */
class EventWaiverAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['event_id', 'user_id', 'name', 'version', 'body', 'accepted_at'];

    protected $casts = ['accepted_at' => 'datetime'];
}
