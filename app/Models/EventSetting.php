<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a group's leader chose about sign-up for one event. */
class EventSetting extends Model
{
    public const GUEST_LISTS = ['members', 'count', 'leaders'];

    protected $fillable = [
        'capacity', 'guest_list', 'hide_location', 'signup_url', 'venue_id', 'access', 'ages', 'photos',
        'picture_key', 'picture_widths', 'picture_alt', 'invite_only', 'approval', 'guest_limit', 'opens_days', 'closes_hours', 'postponed_at',
        'questions', 'waiver', 'outdoors', 'weather_city_id',
    ];

    protected $casts = [
        'capacity' => 'integer', 'hide_location' => 'boolean', 'access' => 'array', 'photos' => 'boolean', 'picture_widths' => 'array',
        'invite_only' => 'boolean', 'approval' => 'boolean', 'guest_limit' => 'integer', 'opens_days' => 'integer', 'closes_hours' => 'integer', 'postponed_at' => 'datetime', 'questions' => 'array', 'outdoors' => 'boolean', 'weather_city_id' => 'integer',
    ];
}
