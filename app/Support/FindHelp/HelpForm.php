<?php

namespace App\Support\FindHelp;

use App\Models\HelpResource;
use App\Support\Listings\ListingForm;
use Illuminate\Validation\Rule;

/** The edit form for a Find Help record: its choices, its checks, and the translation to and from a stored record. */
class HelpForm
{
    /**
     * What an editor can set. Only ready (and, while the site is private, pending) records reach a public page.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        'pending' => 'Listed from published sources, not confirmed',
        'ready' => 'Confirmed by an editor',
        'hold' => 'On hold: a lead (never shown)',
        'closed' => 'Closed for a time (never shown)',
    ];

    public const PRIORITIES = ['high' => 'High', 'standard' => 'Standard'];

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'types' => HelpDirectory::TYPES, 'scopes' => HelpDirectory::SCOPES, 'statuses' => self::STATUSES, 'methods' => HelpDirectory::METHODS,
            'priorities' => self::PRIORITIES, 'areas' => HelpDirectory::AREAS, 'needs' => HelpCategories::tree(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function withSchemes(array $input): array
    {
        $input = ListingForm::withSchemes($input);
        $url = isset($input['cta_url']) && is_string($input['cta_url']) ? trim($input['cta_url']) : '';
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $input['cta_url'] = "https://{$url}";
        }

        return $input;
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:200',
            'scope' => ['required', Rule::in(array_keys(HelpDirectory::SCOPES))],
            'type' => ['required', Rule::in(array_keys(HelpDirectory::TYPES))],
            'description' => 'required|string|max:1000',
            'intake' => 'nullable|string|max:2000',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'show_email' => 'boolean',
            'address' => 'nullable|string|max:250',
            'show_address' => 'boolean',
            'cta_url' => 'nullable|string|max:1000|url:http,https',
            'cta_directory' => 'boolean',
            'categories' => 'required|array|min:1|max:12',
            'categories.*' => ['string', Rule::in(HelpCategories::ids())],
            'areas' => 'required|array|min:1|max:10',
            'areas.*' => ['string', Rule::in(array_keys(HelpDirectory::AREAS))],
            'audience' => 'nullable|string|max:300',
            'hours' => 'nullable|string|max:500',
            'eligibility' => 'nullable|string|max:2000',
            'cost' => 'nullable|string|max:300',
            'languages' => 'nullable|string|max:200',
            'organization' => 'nullable|string|max:200',
            'sources' => 'nullable|array|max:15',
            'sources.*.label' => 'required|string|max:200',
            'sources.*.url' => 'required|string|max:1000|url:http,https',
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'closed_until' => 'nullable|date',
            'urgent' => 'boolean',
            'priority' => ['required', Rule::in(array_keys(self::PRIORITIES))],
            'confirmed_on' => 'nullable|date|before_or_equal:today',
            'confirmed_method' => ['nullable', Rule::in(['', ...array_keys(HelpDirectory::METHODS)])],
            'checked_on' => 'nullable|date',
            'internal_notes' => 'nullable|string|max:5000',
            'is_hidden' => 'boolean',
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'sources.*.label.required' => 'Name each source.',
            'sources.*.url.required' => 'Give the web address of each source.',
            'sources.*.url.url' => 'A source address must start with http:// or https://.',
            'categories.required' => 'Choose at least one kind of help.',
            'categories.min' => 'Choose at least one kind of help.',
            'areas.required' => 'Choose at least one area the record serves.',
            'areas.min' => 'Choose at least one area the record serves.',
        ];
    }

    /**
     * The form as the screen shows it: every box a string, a list of ids or a list of rows. A new record starts listed
     * (not confirmed) and hidden.
     *
     * @return array<string, mixed>
     */
    public static function values(?HelpResource $r): array
    {
        $s = fn (mixed $v): string => $v === null ? '' : (string) $v;

        return [
            'name' => $s($r?->name), 'scope' => $r ? $s($r->scope) : 'local', 'type' => $r ? $s($r->type) : 'direct',
            'description' => $s($r?->description), 'intake' => $s($r?->intake),
            'phone' => $s($r?->phone), 'email' => $s($r?->email), 'show_email' => $r ? (bool) $r->show_email : true,
            'address' => $s($r?->address), 'show_address' => $r ? (bool) $r->show_address : true,
            'cta_url' => $s($r?->cta_url), 'cta_directory' => $r ? (bool) $r->cta_directory : false,
            'categories' => array_values(array_map('strval', $r?->categories ?? [])),
            'areas' => array_values(array_map('strval', $r?->areas ?? [])),
            'audience' => implode(', ', $r?->audience ?? []),
            'hours' => $s($r?->hours), 'eligibility' => $s($r?->eligibility), 'cost' => $s($r?->cost), 'languages' => $s($r?->languages),
            'organization' => $s($r?->organization),
            'sources' => array_map(fn (array $row) => ['label' => $s($row['label'] ?? ''), 'url' => $s($row['url'] ?? '')], $r?->sources ?? []),
            'status' => $r ? $s($r->status) : 'pending',
            'closed_until' => $r?->closed_until ? $r->closed_until->format('Y-m-d') : '',
            'urgent' => $r ? (bool) $r->urgent : false,
            'priority' => $r ? $s($r->priority) : 'standard',
            'confirmed_on' => $r?->confirmed_on ? $r->confirmed_on->format('Y-m-d') : '',
            'confirmed_method' => $s($r?->confirmed_method),
            'checked_on' => $r?->checked_on ? $r->checked_on->format('Y-m-d') : '',
            'internal_notes' => $s($r?->internal_notes),
            'is_hidden' => $r ? (bool) $r->is_hidden : true,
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
        $order = array_flip(HelpCategories::ids());
        $categories = array_values(array_unique(array_map('strval', $data['categories'] ?? [])));
        usort($categories, fn ($a, $b) => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));
        $areaOrder = array_flip(array_keys(HelpDirectory::AREAS));
        $areas = array_values(array_unique(array_map('strval', $data['areas'] ?? [])));
        usort($areas, fn ($a, $b) => ($areaOrder[$a] ?? 0) <=> ($areaOrder[$b] ?? 0));

        return [
            'name' => $text('name'), 'scope' => $data['scope'], 'type' => $data['type'],
            'description' => $text('description'), 'intake' => $orNull('intake'),
            'phone' => $text('phone'), 'email' => $text('email'), 'show_email' => (bool) ($data['show_email'] ?? true),
            'address' => $text('address'), 'show_address' => (bool) ($data['show_address'] ?? true),
            'cta_url' => $text('cta_url'), 'cta_directory' => (bool) ($data['cta_directory'] ?? false),
            'categories' => $categories, 'areas' => $areas,
            'audience' => array_values(array_filter(array_map('trim', explode(',', $text('audience'))), fn ($a) => $a !== '')),
            'hours' => $text('hours'), 'eligibility' => $orNull('eligibility'), 'cost' => $text('cost'), 'languages' => $text('languages'),
            'organization' => $text('organization'),
            'sources' => array_values(array_map(fn (array $row) => ['label' => trim($row['label']), 'url' => trim($row['url'])], $data['sources'] ?? [])),
            'status' => $data['status'], 'closed_until' => ($data['closed_until'] ?? null) ?: null,
            'urgent' => (bool) ($data['urgent'] ?? false), 'priority' => $data['priority'],
            'confirmed_on' => ($data['confirmed_on'] ?? null) ?: null, 'confirmed_method' => (string) ($data['confirmed_method'] ?? ''),
            'checked_on' => ($data['checked_on'] ?? null) ?: null,
            'internal_notes' => $orNull('internal_notes'),
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
        ];
    }
}
