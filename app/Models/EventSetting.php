<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a group's leader chose about sign-up for one event. */
class EventSetting extends Model
{
    public const GUEST_LISTS = ['members', 'count', 'leaders'];

    /** When a place opens: the next person is moved up, is offered it for a time, or a leader chooses. */
    public const WAITLIST_MODES = ['auto', 'offer', 'manual'];

    protected $fillable = [
        'capacity', 'guest_list', 'hide_location', 'signup_url', 'venue_id', 'access', 'ages', 'photos',
        'picture_key', 'picture_widths', 'picture_alt', 'invite_only', 'approval', 'guest_limit', 'opens_days', 'closes_hours', 'postponed_at',
        'questions', 'waiver', 'outdoors', 'weather_city_id', 'publish_at', 'formatted', 'online_option', 'online_capacity', 'self_check_in', 'require_code', 'check_in_code', 'guest_check_in', 'waitlist_mode', 'offer_hours', 'admissions', 'guest_questions', 'pinned_at',
    ];

    protected $casts = [
        'capacity' => 'integer', 'hide_location' => 'boolean', 'access' => 'array', 'photos' => 'boolean', 'picture_widths' => 'array',
        'invite_only' => 'boolean', 'approval' => 'boolean', 'guest_limit' => 'integer', 'opens_days' => 'integer', 'closes_hours' => 'integer', 'postponed_at' => 'datetime', 'pinned_at' => 'datetime', 'questions' => 'array', 'outdoors' => 'boolean', 'weather_city_id' => 'integer', 'publish_at' => 'datetime', 'formatted' => 'boolean', 'online_option' => 'boolean', 'online_capacity' => 'integer', 'self_check_in' => 'boolean', 'require_code' => 'boolean', 'guest_check_in' => 'boolean', 'offer_hours' => 'integer', 'admissions' => 'array', 'guest_questions' => 'boolean',
    ];
}
