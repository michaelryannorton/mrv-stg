<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which version of the terms a person accepted, and when they stated they are 18 or over. */
class TermsAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'version', 'adult_confirmed_at', 'accepted_at'];

    protected $casts = ['adult_confirmed_at' => 'datetime', 'accepted_at' => 'datetime'];
}
