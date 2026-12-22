<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's note that something on a Find Help listing is wrong. It holds no name or contact; staff read it on /manage/find-help/reports. */
class HelpReport extends Model
{
    /** What the visitor says is wrong. */
    public const KINDS = [
        'phone' => 'The phone number or address is wrong',
        'hours' => 'The hours are different',
        'closed' => 'It has closed or moved',
        'details' => 'Who can use it, the cost or the services are different',
        'other' => 'Something else',
    ];

    protected $fillable = ['help_resource_id', 'kind', 'description', 'status', 'handled_on', 'handled_by'];

    protected $casts = ['handled_on' => 'date:Y-m-d'];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(HelpResource::class, 'help_resource_id');
    }
}
