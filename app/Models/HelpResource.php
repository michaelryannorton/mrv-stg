<?php

namespace App\Models;

use App\Models\Concerns\ReviewedRecord;
use Illuminate\Database\Eloquent\Model;

/** A program, referral or directory that helps people in the High Desert. Public pages read it only through App\Support\FindHelp\HelpDirectory. */
class HelpResource extends Model
{
    use ReviewedRecord;

    protected $fillable = [
        'source_id', 'slug', 'name', 'scope', 'type', 'description', 'intake', 'phone', 'email', 'show_email', 'address', 'show_address',
        'cta_url', 'cta_directory', 'categories', 'areas', 'audience', 'hours', 'eligibility', 'cost', 'languages', 'organization', 'sources',
        'evidence', 'status', 'closed_until', 'urgent', 'priority', 'queue_rank', 'confirmed_on', 'confirmed_method', 'confirmed_by',
        'checked_on', 'related', 'editorial_note', 'internal_notes', 'is_hidden', 'updated_by',
    ];

    protected $casts = [
        'categories' => 'array', 'areas' => 'array', 'audience' => 'array', 'sources' => 'array', 'evidence' => 'array', 'related' => 'array',
        'show_email' => 'boolean', 'show_address' => 'boolean', 'cta_directory' => 'boolean', 'urgent' => 'boolean', 'is_hidden' => 'boolean',
        'closed_until' => 'date:Y-m-d', 'confirmed_on' => 'date:Y-m-d', 'checked_on' => 'date:Y-m-d',
    ];
}
