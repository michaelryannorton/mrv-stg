<?php

namespace App\Support\Galleries;

use App\Models\Gallery;
use App\Support\Collections\Collections;
use App\Support\Listings\ListingForm;
use Illuminate\Validation\Rule;

/** The edit form for an art gallery record: its choices, its checks, and the translation to and from a stored record. */
class GalleryForm
{
    /**
     * What a record is, as the screen asks it. The first three can be shown; the rest are kept for staff and never shown.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'gallery' => 'Gallery',
        'adjacent' => 'Studio, garden or workshop',
        'program' => 'Art group or program',
        'hold' => 'On hold (never shown)',
        'historical' => 'Historical evidence only (never shown)',
        'group' => 'A group of galleries, not a place (never shown)',
        'related' => 'A related brand (never shown)',
    ];

    public const SHOWABLE_TYPES = ['gallery', 'adjacent', 'program'];

    /** @var array<string, string> */
    public const VISIT = GalleryDirectory::VISIT;

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'types' => self::TYPES,
            'confirm_methods' => Collections::CONFIRM_METHODS,
            'visit' => self::VISIT,
            'areas' => Gallery::query()->distinct()->orderBy('area')->pluck('area')->all(),
            'cities' => Gallery::query()->distinct()->orderBy('city')->pluck('city')->all(),
        ];
    }

    /**
     * The places a record may sit inside: those that are not themselves inside another place.
     *
     * @return list<array{id: int, name: string, city: string}>
     */
    public static function parents(): array
    {
        return Gallery::query()->whereNull('parent_id')->orderBy('name')->get(['id', 'name', 'city'])
            ->map(fn (Gallery $g) => ['id' => $g->id, 'name' => $g->name, 'city' => $g->city])->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function withSchemes(array $input): array
    {
        return ListingForm::withSchemes($input);
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'city' => 'required|string|max:100',
            'area' => 'required|string|max:60',
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'parent_id' => 'nullable|integer|exists:galleries,id',
            'venue_type' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:250',
            'hours_note' => 'nullable|string|max:500',
            'visit' => ['required', Rule::in(array_keys(self::VISIT))],
            'focus' => 'nullable|string|max:300',
            'summary' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'show_contact' => 'boolean',
            'elsewhere_kind' => ['nullable', Rule::in(['', 'museum'])],
            'elsewhere_slug' => 'nullable|string|max:120',
            'sources' => 'nullable|array|max:15',
            'sources.*.label' => 'required|string|max:200',
            'sources.*.url' => 'required|string|max:1000|url:http,https',
            'confirmed_on' => 'nullable|date|before_or_equal:today',
            'confirmed_method' => ['nullable', Rule::in(['', ...array_keys(Collections::CONFIRM_METHODS)])],
            'checked_on' => 'nullable|date',
            'internal_notes' => 'nullable|string|max:5000',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'sources.*.label.required' => 'Name each source.',
            'sources.*.url.required' => 'Give the web address of each source.',
            'sources.*.url.url' => 'A source address must start with http:// or https://.',
        ];
    }

    /** The type a stored record shows as on the screen. */
    public static function typeOf(Gallery $g): string
    {
        return match ($g->state) {
            'gallery_candidate' => 'gallery',
            'adjacent_candidate' => 'adjacent',
            default => $g->state,
        };
    }

    /**
     * The form as the screen shows it: every box a string (or a list of rows), so it can be typed into. A new record
     * starts hidden, not confirmed, and with its contact shown.
     *
     * @return array<string, mixed>
     */
    public static function values(?Gallery $g): array
    {
        $s = fn (mixed $v): string => $v === null ? '' : (string) $v;

        return [
            'name' => $s($g?->name), 'city' => $s($g?->city), 'area' => $s($g?->area),
            'type' => $g ? self::typeOf($g) : 'gallery',
            'parent_id' => $s($g?->parent_id),
            'venue_type' => $s($g?->venue_type), 'location' => $s($g?->location), 'hours_note' => $s($g?->hours_note),
            'visit' => $g ? $s($g->visit) : 'check',
            'focus' => $s($g?->focus), 'summary' => $s($g?->summary),
            'phone' => $s($g?->phone), 'email' => $s($g?->email),
            'show_contact' => $g ? (bool) $g->show_contact : true,
            'elsewhere_kind' => $s($g?->elsewhere_kind), 'elsewhere_slug' => $s($g?->elsewhere_slug),
            'sources' => array_map(fn (array $row) => ['label' => $s($row['label'] ?? ''), 'url' => $s($row['url'] ?? '')], $g?->sources ?? []),
            'confirmed_on' => $g?->confirmed_on ? $g->confirmed_on->format('Y-m-d') : '',
            'confirmed_method' => $s($g?->confirmed_method),
            'checked_on' => $g?->checked_on ? $g->checked_on->format('Y-m-d') : '',
            'internal_notes' => $s($g?->internal_notes),
        ];
    }

    /**
     * The columns to store from checked data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function record(array $data, ?Gallery $existing = null): array
    {
        $text = fn (string $key): string => trim((string) ($data[$key] ?? ''));
        $orNull = fn (string $key): ?string => $text($key) !== '' ? $text($key) : null;
        $type = $data['type'];
        $showable = in_array($type, self::SHOWABLE_TYPES, true);

        return [
            'name' => $text('name'), 'city' => $text('city'), 'area' => $text('area'),
            'state' => $showable ? "{$type}_candidate" : $type,
            // A program keeps its own kind; a record that is not shown keeps the kind it had.
            'kind' => $showable ? $type : ($existing?->kind ?: 'gallery'),
            'parent_id' => ($data['parent_id'] ?? '') === '' || $data['parent_id'] === null ? null : (int) $data['parent_id'],
            'venue_type' => $text('venue_type'), 'location' => $text('location'), 'hours_note' => $text('hours_note'),
            'visit' => $data['visit'],
            'focus' => $text('focus'), 'summary' => $orNull('summary'),
            'phone' => $text('phone'), 'email' => $text('email'),
            'show_contact' => (bool) ($data['show_contact'] ?? true),
            'elsewhere_kind' => $text('elsewhere_kind'), 'elsewhere_slug' => $text('elsewhere_slug'),
            'sources' => array_values(array_map(fn (array $row) => ['label' => trim($row['label']), 'url' => trim($row['url'])], $data['sources'] ?? [])),
            'confirmed_on' => ($data['confirmed_on'] ?? null) ?: null, 'confirmed_method' => (string) ($data['confirmed_method'] ?? ''),
            'needs_check' => empty($data['confirmed_on']),
            'checked_on' => ($data['checked_on'] ?? null) ?: null,
            'internal_notes' => $orNull('internal_notes'),
        ];
    }
}
