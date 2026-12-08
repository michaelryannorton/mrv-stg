<?php

namespace App\Support\Markets;

use App\Models\Market;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The market edit form: its choices, its checks, and the translation to and from a stored record. */
class MarketForm
{
    /** The same names, in the same order, as REGION_META in resources/js/lib/mrv/markets.ts (a test compares them). */
    public const REGIONS = [
        'Victor Valley',
        'Victor Valley / West High Desert',
        'San Gabriel Mountains / West High Desert',
        'Barstow Area',
        'Big Bear Valley / San Bernardino Mountains',
        'San Bernardino Mountains',
        'Antelope Valley',
    ];

    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'tiktok' => 'TikTok', 'youtube' => 'YouTube'];

    public const PROGRAM_ANSWERS = ['no' => 'Not listed', 'yes' => 'Accepted', 'unconfirmed' => 'Not confirmed'];

    private const TEXT = [
        'name', 'city', 'region', 'venue_name', 'address', 'description', 'location_notes', 'parking_notes', 'schedule_text',
        'check_note', 'website', 'phone', 'email', 'operator_name',
    ];

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'regions' => self::REGIONS,
            'platforms' => self::PLATFORMS,
            'programs' => MarketDirectory::PROGRAMS,
            'programAnswers' => self::PROGRAM_ANSWERS,
            'kinds' => MarketSeasons::KINDS,
            'days' => MarketSeasons::DAYS,
        ];
    }

    /**
     * An address typed without "https://" gets it.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function withSchemes(array $input): array
    {
        $fix = function (mixed $url): mixed {
            $url = is_string($url) ? trim($url) : $url;

            return is_string($url) && $url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) ? "https://{$url}" : $url;
        };

        if (array_key_exists('website', $input)) {
            $input['website'] = $fix($input['website']);
        }
        if (is_array($input['links'] ?? null)) {
            $input['links'] = array_map($fix, $input['links']);
        }

        return $input;
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'city' => 'required|string|max:80',
            'region' => ['required', Rule::in(self::REGIONS)],
            'venue_name' => 'nullable|string|max:200',
            'address' => 'nullable|string|max:250',
            'latitude' => 'nullable|required_with:longitude|numeric|between:32,43',
            'longitude' => 'nullable|required_with:latitude|numeric|between:-125,-113',
            'description' => 'nullable|string|max:500',
            'why_visit' => 'nullable|string|max:1000',
            'location_notes' => 'nullable|string|max:500',
            'parking_notes' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'operator_name' => 'nullable|string|max:200',
            'website' => 'nullable|string|url:http,https|max:500',
            'links' => 'nullable|array:'.implode(',', array_keys(self::PLATFORMS)),
            'links.*' => 'nullable|string|url:http,https|max:500',
            'products' => 'nullable|string|max:1000',
            'programs' => 'nullable|array:'.implode(',', array_keys(MarketDirectory::PROGRAMS)),
            'programs.*' => [Rule::in(array_keys(self::PROGRAM_ANSWERS))],
            'schedule_text' => 'nullable|string|max:300',
            'seasons' => 'required|array|min:1|max:6',
            'seasons.*.kind' => ['required', Rule::in(array_keys(MarketSeasons::KINDS))],
            'seasons.*.label' => 'nullable|string|max:60',
            'seasons.*.from' => 'nullable|string|max:10',
            'seasons.*.to' => 'nullable|string|max:10',
            'seasons.*.days' => 'required|array|min:1|max:7',
            'seasons.*.days.*.day' => ['required', Rule::in(MarketSeasons::DAYS)],
            'seasons.*.days.*.opens' => 'required|date_format:H:i',
            'seasons.*.days.*.closes' => 'required|date_format:H:i',
            'closed_dates' => 'nullable|array|max:40',
            'closed_dates.*' => 'required|date_format:Y-m-d',
            'needs_check' => 'boolean',
            'check_note' => 'nullable|string|max:500',
            'checked_on' => 'nullable|date_format:Y-m-d|before_or_equal:'.MarketSeasons::today(),
            'internal_notes' => 'nullable|string|max:5000',
            'is_hidden' => 'boolean',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'seasons.required' => 'Add at least one season.',
            'seasons.*.days.required' => 'Add a day and its hours.',
            'seasons.*.days.*.opens.*' => 'Give the opening time.',
            'seasons.*.days.*.closes.*' => 'Give the closing time.',
            'closed_dates.*.*' => 'Each closed date needs a date, or remove the line.',
            'checked_on.before_or_equal' => 'The date last checked cannot be in the future.',
            'website.url' => 'Give a web address that starts with http or https.',
            'links.*.url' => 'Give a web address that starts with http or https.',
        ];
    }

    /** The checks that compare one answer with another. */
    public static function check(Validator $validator): void
    {
        foreach ((array) ($validator->getData()['seasons'] ?? []) as $i => $season) {
            $kind = $season['kind'] ?? '';
            $from = (string) ($season['from'] ?? '');
            $to = (string) ($season['to'] ?? '');

            if ($kind === 'yearly') {
                foreach (['from' => $from, 'to' => $to] as $end => $value) {
                    if (! self::isMonthDay($value)) {
                        $validator->errors()->add("seasons.{$i}.{$end}", 'Choose a month and day.');
                    }
                }
            }
            if ($kind === 'dated') {
                if (! self::isDate($from) || ! self::isDate($to)) {
                    $validator->errors()->add("seasons.{$i}.from", 'Give the first and last dates.');
                } elseif ($to < $from) {
                    $validator->errors()->add("seasons.{$i}.to", 'The last date is before the first.');
                }
            }
            foreach ((array) ($season['days'] ?? []) as $j => $day) {
                if (($day['opens'] ?? '') !== '' && ($day['closes'] ?? '') !== '' && ($day['closes'] ?? '') <= ($day['opens'] ?? '')) {
                    $validator->errors()->add("seasons.{$i}.days.{$j}.closes", 'The closing time is not after the opening time.');
                }
            }
        }
    }

    private static function isMonthDay(string $value): bool
    {
        // A leap year, so that February 29 is allowed.
        return preg_match('/^(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2028);
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * The columns to store from checked input. The map point is the caller's to settle.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function record(array $data, ?Market $market): array
    {
        $record = [];
        foreach (self::TEXT as $key) {
            $record[$key] = trim((string) ($data[$key] ?? ''));
        }

        // Platforms keep their order; new ones follow. A platform the form does not offer is left as it is.
        $typed = array_filter(array_map(fn ($url) => trim((string) $url), $data['links'] ?? []));
        $links = [];
        foreach ($market->links ?? [] as $link) {
            $platform = $link['platform'];
            if (! isset(self::PLATFORMS[$platform])) {
                $links[] = $link;
            } elseif (isset($typed[$platform])) {
                $links[] = ['platform' => $platform, 'url' => $typed[$platform]];
                unset($typed[$platform]);
            }
        }
        foreach (array_keys(self::PLATFORMS) as $platform) {
            if (isset($typed[$platform])) {
                $links[] = ['platform' => $platform, 'url' => $typed[$platform]];
            }
        }

        $closed = array_values(array_unique($data['closed_dates'] ?? []));
        sort($closed);

        return $record + [
            'why_visit' => $data['why_visit'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'links' => $links,
            'products' => array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($data['products'] ?? '')))))),
            'programs' => array_filter($data['programs'] ?? [], fn ($answer) => $answer !== 'no'),
            'seasons' => array_values(array_map(fn (array $season) => [
                'kind' => $season['kind'],
                'label' => trim((string) ($season['label'] ?? '')),
                'from' => in_array($season['kind'], ['yearly', 'dated'], true) ? $season['from'] : null,
                'to' => in_array($season['kind'], ['yearly', 'dated'], true) ? $season['to'] : null,
                'days' => array_values(array_map(fn (array $d) => ['day' => $d['day'], 'opens' => $d['opens'], 'closes' => $d['closes']], $season['days'])),
            ], $data['seasons'])),
            'closed_dates' => $closed,
            'needs_check' => (bool) ($data['needs_check'] ?? false),
            'checked_on' => $data['checked_on'] ?? null,
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
        ];
    }

    /**
     * The form's starting answers.
     *
     * @return array<string, mixed>
     */
    public static function values(?Market $market): array
    {
        $values = [];
        foreach (self::TEXT as $key) {
            $values[$key] = (string) ($market?->{$key} ?? '');
        }
        $links = array_column($market->links ?? [], 'url', 'platform');

        return [
            ...$values,
            'region' => $market->region ?? self::REGIONS[0],
            'latitude' => (string) ($market?->latitude ?? ''),
            'longitude' => (string) ($market?->longitude ?? ''),
            'why_visit' => (string) ($market?->why_visit ?? ''),
            'internal_notes' => (string) ($market?->internal_notes ?? ''),
            'links' => array_map(fn (string $platform) => $links[$platform] ?? '', array_combine(array_keys(self::PLATFORMS), array_keys(self::PLATFORMS))),
            'products' => implode(', ', array_map(fn (string $p) => str_replace('_', ' ', $p), $market->products ?? [])),
            'programs' => array_merge(array_fill_keys(array_keys(MarketDirectory::PROGRAMS), 'no'), $market->programs ?? []),
            'seasons' => array_map(fn (array $s) => [
                'kind' => $s['kind'],
                'label' => (string) ($s['label'] ?? ''),
                'from' => (string) ($s['from'] ?? ''),
                'to' => (string) ($s['to'] ?? ''),
                'days' => $s['days'],
            ], $market->seasons ?? [['kind' => 'all_year', 'days' => [['day' => 'Saturday', 'opens' => '', 'closes' => '']]]]),
            'closed_dates' => $market->closed_dates ?? [],
            'needs_check' => (bool) ($market?->needs_check ?? false),
            'checked_on' => $market === null ? MarketSeasons::today() : ($market->checked_on?->toDateString() ?? ''),
            'is_hidden' => (bool) ($market?->is_hidden ?? false),
        ];
    }
}
