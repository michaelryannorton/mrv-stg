<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The rule behind a group's repeating event. Each date is an ordinary event of the group. */
class GroupEventSeries extends Model
{
    public const FREQUENCIES = ['weekly', 'fortnightly', 'monthly_date', 'monthly_weekday'];

    protected $table = 'group_event_series';

    protected $fillable = [
        'community_group_id', 'created_by', 'frequency', 'anchor_date', 'anchor_index', 'next_index', 'until', 'ended_at', 'details',
    ];

    protected $casts = [
        'anchor_date' => 'date:Y-m-d',
        'until' => 'date:Y-m-d',
        'ended_at' => 'datetime',
        'details' => 'array',
        'anchor_index' => 'integer',
        'next_index' => 'integer',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    /** Every date, past the rule that hides a group's events elsewhere. */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'group_series_id')->withoutGlobalScope(Event::PUBLIC_ONLY);
    }
}
