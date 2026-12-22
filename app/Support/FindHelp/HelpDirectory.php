<?php

namespace App\Support\FindHelp;

use App\Models\HelpResource;
use App\Support\ExternalUrl;
use Carbon\CarbonImmutable;

/**
 * The one way Find Help records reach a public page: a fixed list of fields. Research notes, internal notes, the lookup
 * evidence, related-record notes, the record id, hidden records, and records on hold or closed are never part of it.
 *
 * Who sees what: a record an editor has confirmed (ready) is always sent. A record listed from published sources that
 * nobody has confirmed (pending) is sent only while the site is private (the invite-only gate, or the local
 * environment), as ArtDirectory does for unapproved pictures. An email that names a person, and an address an editor
 * switched off, are not sent. Outside addresses pass through ExternalUrl; text is plain and the page escapes it.
 */
class HelpDirectory
{
    /** The communities the research covered, in the order the page lists them. */
    public const PLACES = [
        'victorville' => 'Victorville', 'hesperia' => 'Hesperia', 'apple-valley' => 'Apple Valley',
        'adelanto' => 'Adelanto', 'barstow' => 'Barstow', 'lucerne-valley' => 'Lucerne Valley',
    ];

    /** Every service area id the research uses. */
    public const AREAS = [
        ...self::PLACES,
        'county' => 'San Bernardino County', 'state' => 'California', 'national' => 'United States',
        'regional-unspecified' => 'High Desert (area not stated)',
    ];

    public const TYPES = [
        'direct' => 'Provides services', 'directory' => 'A directory: a list of other providers', 'referral' => 'Refers you to services',
        'benefits' => 'Benefits you can apply for', 'reporting' => 'A reporting line', 'crisis' => 'Crisis support',
    ];

    public const SCOPES = ['local' => 'Local', 'county' => 'County or regional', 'state' => 'California', 'national' => 'National'];

    public const METHODS = ['phone' => 'By phone', 'visit' => 'In person', 'email' => 'By email', 'provider_page' => 'From the provider’s own page'];

    public function isPrivate(): bool
    {
        return (bool) config('app.invite_only') || app()->environment('local');
    }

    /** @return list<array<string, mixed>> */
    public function cards(): array
    {
        return $this->visible()->orderBy('name')->get()->map(fn (HelpResource $r) => $this->card($r))->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function detail(string $slug): ?array
    {
        $r = $this->visible()->where('slug', $slug)->first();
        if ($r === null) {
            return null;
        }

        $sources = [];
        foreach ($r->sources ?? [] as $source) {
            if ($url = ExternalUrl::web($source['url'] ?? null)) {
                $sources[] = ['label' => (string) ($source['label'] ?? 'Source'), 'url' => $url];
            }
        }

        return [
            ...$this->card($r),
            'intake' => $this->text($r->intake),
            'eligibility' => $this->text($r->eligibility),
            'languages' => $this->text($r->languages),
            'audience' => array_values(array_filter(array_map('strval', $r->audience ?? []))),
            'address' => $r->show_address ? $this->text($r->address) : null,
            'email' => $r->show_email && filter_var($r->email, FILTER_VALIDATE_EMAIL) ? $r->email : null,
            'areas_label' => implode(', ', array_filter(array_map(fn ($id) => self::AREAS[$id] ?? null, $r->areas ?? []))),
            'categories_labels' => array_values(array_filter(array_map(fn ($id) => ($label = HelpCategories::label((string) $id)) ? ['id' => $id, 'label' => $label] : null, $r->categories ?? []))),
            'sources' => $sources,
            'checked_label' => $r->checked_on ? 'Listed from published sources on '.CarbonImmutable::parse($r->checked_on)->format('F j, Y') : null,
        ];
    }

    /** Whether a public page would send this record now. */
    public function shows(HelpResource $r): bool
    {
        return ! $r->is_hidden && ($r->status === 'ready' || ($r->status === 'pending' && $this->isPrivate()));
    }

    private function visible()
    {
        $private = $this->isPrivate();

        return HelpResource::query()->where('is_hidden', false)
            ->where(fn ($w) => $w->where('status', 'ready')->when($private, fn ($p) => $p->orWhere('status', 'pending')));
    }

    /** @return array<string, mixed> */
    private function card(HelpResource $r): array
    {
        $confirmed = $r->status === 'ready' && $r->confirmed_on !== null;

        return [
            'slug' => $r->slug,
            'name' => $r->name,
            'scope' => $r->scope,
            'type' => $r->type,
            'type_label' => self::TYPES[$r->type] ?? self::TYPES['direct'],
            'directory' => $r->cta_directory || $r->type === 'directory',
            'description' => $r->description,
            'categories' => array_values(array_map('strval', $r->categories ?? [])),
            'areas' => array_values(array_map('strval', $r->areas ?? [])),
            'phone' => $this->text($r->phone),
            'phone_link' => $this->phoneLink($r->phone),
            'hours' => $this->text($r->hours),
            'cost' => $this->text($r->cost),
            'cta' => ExternalUrl::web($r->cta_url),
            'urgent' => $r->urgent,
            'confirmed' => $confirmed,
            'confirmed_label' => $confirmed
                ? 'Confirmed with the provider on '.CarbonImmutable::parse($r->confirmed_on)->format('F j, Y').($r->confirmed_method !== '' ? ', '.lcfirst(self::METHODS[$r->confirmed_method] ?? '') : '')
                : null,
        ];
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** A tel: link for a ten-digit number (with an extension if one is written) and for 211, 988 and 911; nothing else. */
    private function phoneLink(string $phone): ?string
    {
        $phone = trim($phone);
        if (in_array($phone, ['211', '988', '911'], true)) {
            return "tel:{$phone}";
        }
        if (preg_match('/^\D*(\d{3})\D*(\d{3})\D*(\d{4})(?:\D+(?:ext\.?|x)\s*(\d{1,6}))?\D*$/i', $phone, $m) !== 1) {
            return null;
        }

        return "tel:+1{$m[1]}{$m[2]}{$m[3]}".(isset($m[4]) ? ";ext={$m[4]}" : '');
    }
}
