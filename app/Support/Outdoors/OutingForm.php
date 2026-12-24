<?php

namespace App\Support\Outdoors;

use App\Models\Outing;
use App\Support\Collections\Collections;
use App\Support\Listings\ListingForm;
use Illuminate\Validation\Rule;

/** The edit form for an outdoor place: its choices, its checks, and the translation to and from a stored record. */
class OutingForm
{
    public const REACH = ['local' => 'Local', 'nearby' => 'Nearby', 'regional' => 'Regional', 'boundary' => 'Boundary'];

    /** What a place's visiting status is called on the screen; the first five are the words visitors see. */
    public const ACCESS = [...OutingDirectory::ACCESS, 'hold' => 'On hold (never shown)'];

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'reach' => self::REACH,
            'access' => self::ACCESS,
            'confirm_methods' => Collections::CONFIRM_METHODS,
            'regions' => Outing::query()->distinct()->orderBy('region')->pluck('region')->all(),
            'kinds' => Outing::query()->distinct()->orderBy('kind')->pluck('kind')->all(),
            'localities' => Outing::query()->distinct()->orderBy('locality')->pluck('locality')->all(),
        ];
    }

    /**
     * The places a record may sit inside: those that are not themselves inside another place.
     *
     * @return list<array{id: int, name: string, locality: string}>
     */
    public static function parents(): array
    {
        return Outing::query()->whereNull('parent_id')->orderBy('name')->get(['id', 'name', 'locality'])
            ->map(fn (Outing $o) => ['id' => $o->id, 'name' => $o->name, 'locality' => $o->locality])->all();
    }

    /**
     * An address typed without "https://" gets it.
     *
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
            'locality' => 'required|string|max:150',
            'region' => 'required|string|max:80',
            'reach' => ['required', Rule::in(array_keys(self::REACH))],
            'kind' => 'required|string|max:30',
            'parent_id' => 'nullable|integer|exists:outings,id',
            'activities' => 'nullable|string|max:1000',
            'access' => ['required', Rule::in(array_keys(self::ACCESS))],
            'summary' => 'nullable|string|max:500',
            'research_note' => 'nullable|string|max:4000',
            'access_note' => 'nullable|string|max:2000',
            'cost_note' => 'nullable|string|max:600',
            'how_to_participate' => 'nullable|string|max:2000',
            'access_detail' => 'nullable|string|max:2000',
            'location_hint' => 'nullable|string|max:250',
            'map_search' => 'nullable|string|max:250',
            'miles' => 'nullable|numeric|between:0,9999',
            'distance_basis' => 'nullable|string|max:30',
            'effort' => 'nullable|string|max:40',
            'gain_ft' => 'nullable|integer|between:0,20000',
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

    /**
     * The form as the screen shows it: every box a string (or a list of rows), so it can be typed into.
     *
     * @return array<string, mixed>
     */
    public static function values(?Outing $o): array
    {
        $s = fn (mixed $v): string => $v === null ? '' : (string) $v;

        return [
            'name' => $s($o?->name), 'parent_id' => $s($o?->parent_id), 'locality' => $s($o?->locality), 'region' => $s($o?->region), 'reach' => $o ? $s($o->reach) : 'local', 'kind' => $s($o?->kind),
            'activities' => implode("\n", $o?->activities ?? []),
            'access' => $o ? $s($o->access) : 'check',
            'summary' => $s($o?->summary), 'research_note' => $s($o?->research_note), 'access_note' => $s($o?->access_note),
            'cost_note' => $s($o?->cost_note), 'how_to_participate' => $s($o?->how_to_participate), 'access_detail' => $s($o?->access_detail),
            'location_hint' => $s($o?->location_hint), 'map_search' => $s($o?->map_search),
            'miles' => $s($o?->miles), 'distance_basis' => $s($o?->distance_basis), 'effort' => $s($o?->effort), 'gain_ft' => $s($o?->gain_ft),
            'sources' => array_map(fn (array $row) => ['label' => $s($row['label'] ?? ''), 'url' => $s($row['url'] ?? '')], $o?->sources ?? []),
            'confirmed_on' => $o?->confirmed_on ? $o->confirmed_on->format('Y-m-d') : '',
            'confirmed_method' => $s($o?->confirmed_method),
            'checked_on' => $o?->checked_on ? $o?->checked_on->format('Y-m-d') : '',
            'internal_notes' => $s($o?->internal_notes),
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
        $orNull = fn (string $key): ?string => $text($key) !== '' ? $text($key) : null;

        return [
            'parent_id' => ($data['parent_id'] ?? '') === '' || $data['parent_id'] === null ? null : (int) $data['parent_id'],
            'name' => $text('name'), 'locality' => $text('locality'), 'region' => $text('region'), 'reach' => $data['reach'], 'kind' => $text('kind'),
            'activities' => array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['activities'] ?? '')) ?: [])))),
            'access' => $data['access'],
            'summary' => $orNull('summary'), 'research_note' => $text('research_note'), 'access_note' => $text('access_note'),
            'cost_note' => $text('cost_note'), 'how_to_participate' => $text('how_to_participate'), 'access_detail' => $text('access_detail'),
            'location_hint' => $text('location_hint'), 'map_search' => $text('map_search'),
            'miles' => ($data['miles'] ?? '') === '' || $data['miles'] === null ? null : round((float) $data['miles'], 1),
            'distance_basis' => $text('distance_basis'), 'effort' => $text('effort'),
            'gain_ft' => ($data['gain_ft'] ?? '') === '' || $data['gain_ft'] === null ? null : (int) $data['gain_ft'],
            'sources' => array_values(array_map(fn (array $row) => ['label' => trim($row['label']), 'url' => trim($row['url'])], $data['sources'] ?? [])),
            'confirmed_on' => ($data['confirmed_on'] ?? null) ?: null, 'confirmed_method' => (string) ($data['confirmed_method'] ?? ''),
            'needs_check' => empty($data['confirmed_on']),
            'checked_on' => ($data['checked_on'] ?? null) ?: null,
            'internal_notes' => $orNull('internal_notes'),
        ];
    }
}
