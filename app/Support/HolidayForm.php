<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** The Holiday Light Tour signup form: its choices and what each path accepts. The public form and the review screen share it. */
class HolidayForm
{
    public const KINDS = [
        'display' => 'Add a light display',
        'event' => 'Add a holiday event or market',
        'change' => 'Update or remove a listing',
        'question' => 'Ask a question',
    ];

    public const TOWNS = ['Adelanto', 'Apple Valley', 'Barstow', 'Hesperia', 'Lucerne Valley', 'Phelan', 'Victorville', 'Pahrump', 'Other'];

    public const STATES = ['CA' => 'California', 'NV' => 'Nevada'];

    public const FEATURES = ['Music-synced lights', 'Walk-through experience', 'Inflatable decorations', 'Themed scenes', 'Photo spot', 'Treats'];

    public const WALK_UP = ['yes' => 'Yes, come on up', 'some' => 'Some areas', 'no' => 'Please view from your car'];

    public const EVENT_TYPES = [
        'Concert or performance', 'Christmas event', 'Santa meeting', 'Tree lighting', 'Holiday market', 'Parade',
        'Community festival', 'Charity or fundraiser', 'Other',
    ];

    public const SETTINGS = ['Indoors', 'Outdoors', 'Indoors and outdoors'];

    public const CHANGES = ['update' => 'Update my listing', 'remove' => 'Remove my listing'];

    public static function signupsOpen(): bool
    {
        return now('America/Los_Angeles')->toDateString() <= config('services.holiday_lights.signups_close');
    }

    /** The choices the screens offer. @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'kinds' => self::KINDS,
            'towns' => self::TOWNS,
            'states' => self::STATES,
            'features' => self::FEATURES,
            'walkUp' => self::WALK_UP,
            'eventTypes' => self::EVENT_TYPES,
            'settings' => self::SETTINGS,
            'changes' => self::CHANGES,
        ];
    }

    /** What a path accepts, apart from the sender's own details. @return array<string, mixed> */
    public static function rules(string $kind): array
    {
        $place = [
            'address' => 'required|string|max:200',
            'town' => ['required', Rule::in(self::TOWNS)],
            'town_other' => 'nullable|required_if:town,Other|string|max:60',
            'state' => ['required', Rule::in(array_keys(self::STATES))],
        ];

        // A year each way: wide enough for any real listing, narrow enough to catch a mistyped year.
        $date = ['date_format:Y-m-d', 'after_or_equal:'.now()->subYear()->toDateString(), 'before_or_equal:'.now()->addYear()->toDateString()];

        $listing = [
            'title' => 'required|string|max:100',
            ...$place,
            'first_date' => ['nullable', ...$date],
            'last_date' => ['nullable', 'after_or_equal:first_date', ...$date],
            'hours' => 'nullable|string|max:200',
            'about' => 'nullable|string|max:2000',
            'photo_url' => 'nullable|url:http,https|max:2048',
            'notes' => 'nullable|string|max:2000',
        ];

        return match ($kind) {
            'display' => [
                ...$listing,
                'features' => 'nullable|array|max:'.count(self::FEATURES),
                'features.*' => [Rule::in(self::FEATURES)],
                'features_other' => 'nullable|string|max:100',
                'radio' => 'nullable|string|max:40',
                'walk_up' => ['required', Rule::in(array_keys(self::WALK_UP))],
            ],
            'event' => [
                ...$listing,
                'first_date' => ['required', ...$date],
                'hours' => 'required|string|max:200',
                'about' => 'required|string|max:2000',
                'event_type' => ['required', Rule::in(self::EVENT_TYPES)],
                'event_type_other' => 'nullable|required_if:event_type,Other|string|max:60',
                'organizer' => 'nullable|string|max:150',
                'venue' => 'nullable|string|max:150',
                'cost' => 'nullable|string|max:200',
                'ticket_url' => 'nullable|url:http,https|max:2048',
                'links' => 'nullable|string|max:1000',
                'setting' => ['nullable', Rule::in(self::SETTINGS)],
                'ages' => 'nullable|string|max:60',
            ],
            'change' => [
                'change_action' => ['required', Rule::in(array_keys(self::CHANGES))],
                ...$place,
                'message' => 'required|string|max:3000',
            ],
            'question' => [
                'message' => 'required|string|max:3000',
                'wants_reply' => 'boolean',
            ],
            default => [],
        };
    }

    /** @return array<string, string> The names validation messages use. */
    public static function names(): array
    {
        return [
            'title' => 'name', 'hours' => 'times', 'town_other' => 'town', 'first_date' => 'first date', 'last_date' => 'last date', 'about' => 'description',
            'photo_url' => 'photo or flyer link', 'ticket_url' => 'ticket or RSVP link', 'walk_up' => 'walk-up choice',
            'event_type' => 'type of event', 'event_type_other' => 'type of event', 'change_action' => 'update or remove choice',
            'message' => 'message',
        ];
    }
}
