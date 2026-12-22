<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A guide for people who lead or want to lead a group. Public pages read it only through App\Support\Leaders\LeaderGuides. */
class LeaderGuide extends Model
{
    protected $fillable = [
        'slug', 'title', 'summary', 'stage', 'position', 'tool', 'body', 'status', 'reviewed_on', 'reviewed_by',
        'checked_on', 'internal_notes', 'is_hidden', 'updated_by',
    ];

    protected $casts = ['is_hidden' => 'boolean', 'position' => 'integer', 'reviewed_on' => 'date:Y-m-d', 'checked_on' => 'date:Y-m-d'];
}
