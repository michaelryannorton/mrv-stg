<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One setting of the whole public site, its value stored as JSON. */
class SiteSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $casts = ['value' => 'array'];
}
