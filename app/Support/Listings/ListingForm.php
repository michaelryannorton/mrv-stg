<?php

namespace App\Support\Listings;

use App\Models\Listing;
use Illuminate\Validation\Rule;

/** The edit form for a listed place: its choices, its checks, and the translation to and from a stored record. */
class ListingForm
{
    public const ADMISSION_KINDS = ['unknown' => 'Not confirmed', 'free' => 'Free', 'paid' => 'Charged', 'park_fee' => 'Park fee may apply'];

    /** @return array<string, mixed> */
    public static function options(string $collection): array
    {
        return [
            'topics' => ListingDirectory::TOPICS,
            'visitModes' => array_map(fn (array $mode) => $mode['label'], ListingDirectory::VISIT_MODES),
            'admissionKinds' => self::ADMISSION_KINDS,
            'communities' => Listing::where('collection', $collection)->orderBy('community')->distinct()->pluck('community')->all(),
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
        if (is_array($input['sources'] ?? null)) {
            $input['sources'] = array_map(function (mixed $row) {
                $url = is_array($row) && is_string($row['url'] ?? null) ? trim($row['url']) : '';
                if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
                    $row['url'] = "https://{$url}";
                }

                return $row;
            }, $input['sources']);
        }

        return $input;
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'community' => 'required|string|max:80',
            'category' => 'nullable|string|max:100',
            'topic' => ['nullable', Rule::in(array_keys(ListingDirectory::TOPICS))],
            'summary' => 'nullable|string|max:500',
            'highlights' => 'nullable|string|max:600',
            'street_address' => 'nullable|string|max:250',
            'operator' => 'nullable|string|max:200',
            'alternate_names' => 'nullable|string|max:1000',
            'visit_mode' => ['required', Rule::in(array_keys(ListingDirectory::VISIT_MODES))],
            'hours' => 'nullable|string|max:500',
            'admission_kind' => ['required', Rule::in(array_keys(self::ADMISSION_KINDS))],
            'adult_usd' => 'nullable|numeric|between:0,9999',
            'admission' => 'nullable|array|max:12',
            'admission.*.who' => 'required|string|max:100',
            'admission.*.usd' => 'nullable|numeric|between:0,9999',
            'admission.*.note' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'visit_notes' => 'nullable|string|max:4000',
            'extras' => 'nullable|array|max:20',
            'extras.*.label' => 'required|string|max:60',
            'extras.*.text' => 'required|string|max:1000',
            'sources' => 'nullable|array|max:15',
            'sources.*.label' => 'required|string|max:200',
            'sources.*.url' => 'required|string|max:1000|url:http,https',
            'needs_check' => 'boolean',
            'checked_on' => 'nullable|date',
            'latitude' => 'nullable|required_with:longitude|numeric|between:32,43',
            'longitude' => 'nullable|required_with:latitude|numeric|between:-125,-113',
            'internal_notes' => 'nullable|string|max:5000',
            'is_hidden' => 'boolean',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'admission.*.who.required' => 'Say who each admission price is for.',
            'extras.*.label.required' => 'Give each note a heading.',
            'extras.*.text.required' => 'Write the note, or remove the row.',
            'sources.*.label.required' => 'Name each source.',
            'sources.*.url.required' => 'Give the web address of each source.',
            'sources.*.url.url' => 'A source address must start with http:// or https://.',
            'latitude.between' => 'The latitude is outside the High Desert; check it.',
            'longitude.between' => 'The longitude is outside the High Desert; check it.',
        ];
    }

    /**
     * The form as the screen shows it: every box a string (or a list of rows), so it can be typed into.
     *
     * @return array<string, mixed>
     */
    public static function values(?Listing $l): array
    {
        $s = fn (mixed $v): string => $v === null ? '' : (string) $v;

        return [
            'name' => $s($l?->name),
            'community' => $s($l?->community),
            'category' => $s($l?->category),
            'topic' => $s($l?->topic),
            'summary' => $s($l?->summary),
            'highlights' => $s($l?->highlights),
            'street_address' => $s($l?->street_address),
            'operator' => $s($l?->operator),
            'alternate_names' => implode("\n", $l?->alternate_names ?? []),
            'visit_mode' => $l?->visit_mode ?? 'unknown',
            'hours' => $s($l?->hours),
            'admission_kind' => $l?->admission_kind ?? 'unknown',
            'adult_usd' => $s($l?->adult_usd),
            'admission' => array_map(fn (array $row) => [
                'who' => $s($row['who'] ?? ''), 'usd' => $s($row['usd'] ?? ''), 'note' => $s($row['note'] ?? ''),
            ], $l?->admission ?? []),
            'phone' => $s($l?->phone),
            'email' => $s($l?->email),
            'visit_notes' => $s($l?->visit_notes),
            'extras' => array_map(fn (array $row) => ['label' => $s($row['label'] ?? ''), 'text' => $s($row['text'] ?? '')], $l?->extras ?? []),
            'sources' => array_map(fn (array $row) => ['label' => $s($row['label'] ?? ''), 'url' => $s($row['url'] ?? '')], $l?->sources ?? []),
            'needs_check' => (bool) $l?->needs_check,
            'checked_on' => $l?->checked_on ? $l->checked_on->format('Y-m-d') : '',
            'latitude' => $s($l?->latitude),
            'longitude' => $s($l?->longitude),
            'internal_notes' => $s($l?->internal_notes),
            'is_hidden' => (bool) $l?->is_hidden,
        ];
    }

    /**
     * The columns to store from checked data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function record(array $data): array
    {
        $text = fn (string $key): string => trim((string) ($data[$key] ?? ''));
        $money = fn (mixed $v): ?float => $v === null || $v === '' ? null : round((float) $v, 2);

        return [
            'name' => $text('name'),
            'community' => $text('community'),
            'category' => $text('category'),
            'topic' => $text('topic'),
            'summary' => $text('summary'),
            'highlights' => $text('highlights'),
            'street_address' => $text('street_address'),
            'operator' => $text('operator'),
            'alternate_names' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['alternate_names'] ?? '')) ?: []))),
            'visit_mode' => $data['visit_mode'],
            'hours' => $text('hours'),
            'admission_kind' => $data['admission_kind'],
            'adult_usd' => $money($data['adult_usd'] ?? null),
            'admission' => array_values(array_map(fn (array $row) => [
                'who' => trim($row['who']), 'usd' => $money($row['usd'] ?? null), 'note' => trim((string) ($row['note'] ?? '')),
            ], $data['admission'] ?? [])),
            'phone' => $text('phone'),
            'email' => $text('email'),
            'visit_notes' => $text('visit_notes') !== '' ? $text('visit_notes') : null,
            'extras' => array_values(array_map(fn (array $row) => ['label' => trim($row['label']), 'text' => trim($row['text'])], $data['extras'] ?? [])),
            'sources' => array_values(array_map(fn (array $row) => ['label' => trim($row['label']), 'url' => trim($row['url'])], $data['sources'] ?? [])),
            'needs_check' => (bool) ($data['needs_check'] ?? false),
            'checked_on' => ($data['checked_on'] ?? null) ?: null,
            'internal_notes' => $text('internal_notes') !== '' ? $text('internal_notes') : null,
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
        ];
    }
}
