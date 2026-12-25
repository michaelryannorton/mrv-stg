<?php

namespace App\Support\Outdoors;

use App\Models\Outing;
use App\Support\ExternalUrl;
use App\Support\Pictures\PlacePicturePresenter;
use Carbon\CarbonImmutable;

/**
 * The one way outing records reach a public page: a fixed list of fields. Internal notes, the record id, map points,
 * hidden records and records on hold are never part of it. Text is plain and the page escapes it; addresses of outside
 * pages pass through ExternalUrl. A record with a parent is shown on its parent's page and is not a card of its own.
 */
class OutingDirectory
{
    /**
     * What an access status means for a visitor, in words. A status never says a place is open: the research did not
     * confirm hours or conditions with the people who manage the places.
     *
     * @var array<string, string>
     */
    public const ACCESS = [
        'listed' => 'Listed as open',
        'check' => 'Confirm before you go',
        'seasonal' => 'Seasonal',
        'scheduled' => 'Set dates or sign-up',
        'permit' => 'Permit needed',
    ];

    /** @return list<array<string, mixed>> */
    public function cards(): array
    {
        $visible = $this->visible()->get();
        $ids = $visible->pluck('id')->all();

        return $visible
            ->filter(fn (Outing $o) => $o->parent_id === null || ! in_array($o->parent_id, $ids, true))
            ->map(fn (Outing $o) => $this->card($o, $visible->where('parent_id', $o->id)->count()))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function detail(string $slug): ?array
    {
        $o = $this->visible()->where('slug', $slug)->first();
        if ($o === null) {
            return null;
        }
        $children = $this->visible()->where('parent_id', $o->id)->orderBy('name')->get();
        $parent = $o->parent_id ? $this->visible()->whereKey($o->parent_id)->first() : null;
        $related = $this->visible()->whereIn('source_id', $o->related ?? [])->orderBy('name')->get();

        $sources = [];
        foreach ($o->sources ?? [] as $source) {
            if ($url = ExternalUrl::web($source['url'] ?? null)) {
                $sources[] = ['label' => (string) ($source['label'] ?? 'Source'), 'url' => $url];
            }
        }

        return [
            ...$this->card($o, $children->count()),
            'pictures' => PlacePicturePresenter::page($o),
            'research_note' => $this->text($o->research_note),
            'access_note' => $this->text($o->access_note),
            'how_to_participate' => $this->text($o->how_to_participate),
            'access_detail' => $this->text($o->access_detail),
            'location_hint' => $o->location_hint !== '' ? $o->location_hint : null,
            'maps_url' => $o->map_search !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($o->map_search) : null,
            'effort' => $o->effort !== '' ? $o->effort : null,
            'gain_ft' => $o->gain_ft,
            'needs_check' => $o->needs_check || $o->access === 'check',
            'sources' => $sources,
            'checked_label' => $o->checked_on ? 'Researched '.CarbonImmutable::parse($o->checked_on)->format('F j, Y') : null,
            'parent' => $parent ? ['slug' => $parent->slug, 'name' => $parent->name] : null,
            'children' => $children->map(fn (Outing $c) => $this->part($c))->values()->all(),
            'related' => $related->map(fn (Outing $r) => $this->part($r))->values()->all(),
        ];
    }

    /** The records a public page may show: not hidden and not on hold. */
    private function visible()
    {
        return PlacePicturePresenter::listed(Outing::query()->with('pictures.media', 'parent.pictures.media')->where('is_hidden', false)->where('access', '!=', 'hold'));
    }

    /** @return array<string, mixed> */
    private function card(Outing $o, int $parts): array
    {
        return [
            'slug' => $o->slug,
            'name' => $o->name,
            'locality' => $o->locality,
            'region' => $o->region,
            'kind' => $o->kind,
            'activities' => $o->activities ?? [],
            'access' => $o->access,
            'access_label' => self::ACCESS[$o->access] ?? self::ACCESS['check'],
            // The visitor's wording, or null while only the research note exists.
            'summary' => $this->text($o->summary),
            'length' => $this->length($o),
            'cost' => $o->cost_note !== '' ? $o->cost_note : null,
            'parts' => $parts,
            'picture' => PlacePicturePresenter::card($o),
        ];
    }

    /** @return array<string, mixed> */
    private function part(Outing $o): array
    {
        return [
            'slug' => $o->slug,
            'name' => $o->name,
            'kind' => $o->kind,
            'length' => $this->length($o),
            'access_label' => self::ACCESS[$o->access] ?? self::ACCESS['check'],
        ];
    }

    private function length(Outing $o): ?string
    {
        if ($o->miles === null) {
            return null;
        }
        $miles = rtrim(rtrim(number_format($o->miles, 1), '0'), '.');

        return trim("{$miles} ".($o->miles == 1.0 ? 'mile' : 'miles').' '.$o->distance_basis);
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
