<?php

namespace App\Support;

use Carbon\CarbonImmutable;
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

    /** The season the pages describe: its year and the last day of signups, as the pages print them. @return array{year: int, closes: string} */
    public static function season(): array
    {
        return [
            'year' => (int) config('services.holiday_lights.year'),
            'closes' => CarbonImmutable::parse(config('services.holiday_lights.signups_close'), 'America/Los_Angeles')->isoFormat('dddd, MMMM D'),
        ];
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

    /** What a refused answer tells the sender. @return array<string, string> */
    public static function messages(): array
    {
        $address = 'Please paste a web address, such as facebook.com/yourpage.';
        $year = 'Please check the year of this date.';

        return [
            'kind.required' => 'Please choose what you would like to do.',
            'kind.in' => 'Signups for '.(int) config('services.holiday_lights.year').' are closed.',
            'contact_name.required' => 'Please tell us your name.',
            'contact_email.required' => 'Please give us your email address.',
            'contact_email.email' => 'Please check the email address.',
            'agreed.accepted' => 'Please read and agree to the terms.',
            'title.required' => 'Please give it a name.',
            'address.required' => 'Please give the street address.',
            'town.required' => 'Please choose a town.',
            'town_other.required_if' => 'Please tell us which town.',
            'state.required' => 'Please choose a state.',
            'first_date.required' => 'Please give the date.',
            'first_date.after_or_equal' => $year,
            'first_date.before_or_equal' => $year,
            'last_date.after_or_equal' => 'The last date cannot be before the first date. Please check both.',
            'last_date.before_or_equal' => $year,
            'date_format' => 'Please choose a date.',
            'hours.required' => 'Please give the start and end times.',
            'about.required' => 'Please describe the event.',
            'walk_up.required' => 'Please choose whether visitors can walk up.',
            'event_type.required' => 'Please choose the type of event.',
            'event_type_other.required_if' => 'Please tell us what kind of event it is.',
            'change_action.required' => 'Please choose update or remove.',
            'message.required' => 'Please write a short message.',
            'photo_url.url' => $address,
            'ticket_url.url' => $address,
            'latitude.required_with' => 'Please give both the latitude and the longitude.',
            'longitude.required_with' => 'Please give both the latitude and the longitude.',
            'latitude.between' => 'That latitude is outside the area of the map.',
            'longitude.between' => 'That longitude is outside the area of the map.',
            'max' => 'Please make this shorter.',
            'required' => 'Please answer this question.',
            'in' => 'Please choose one from the list.',
        ];
    }

    /**
     * People type web addresses without "https://": it is added here, before the answers are checked and stored.
     * Anything that does not look like a web address is left as typed.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function withSchemes(array $input): array
    {
        $fix = function (string $word): string {
            // A comma or full stop after an address is not part of it.
            $bare = rtrim($word, '.,;');

            // A name with a dot and an ending of two or more letters, then perhaps a port, path or query. An email
            // address or "javascript:" does not match.
            if (preg_match('~^(?:[\p{L}\p{N}-]+\.)+\p{L}{2,}(?::\d+)?(?:[/?#]\S*)?$~u', $bare)) {
                return 'https://'.$bare;
            }

            return preg_match('~^https?://~i', $bare) ? $bare : $word;
        };

        $fixed = [];
        foreach (['photo_url', 'ticket_url', 'links'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $fixed[$key] = (string) preg_replace_callback('/\S+/', fn (array $m) => $fix($m[0]), trim($input[$key]));
            }
        }

        return $fixed;
    }
}
