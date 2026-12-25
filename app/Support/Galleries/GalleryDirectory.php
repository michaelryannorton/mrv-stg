<?php

namespace App\Support\Galleries;

use App\Models\Gallery;
use App\Support\ExternalUrl;
use App\Support\Pictures\PlacePicturePresenter;
use Carbon\CarbonImmutable;

/**
 * The one way gallery records reach a public page: a fixed list of fields. Internal notes, the research notes, the
 * record id, map points, hidden records, and records on hold, historical, groups and related brands are never part of
 * it. A personal email address or number is sent only when the record says it may be shown. Text is plain and the page
 * escapes it; addresses of outside pages pass through ExternalUrl.
 */
class GalleryDirectory
{
    /** The research states that may ever be shown. Every other state is never sent, even for a record that is not hidden. */
    public const SHOWABLE_STATES = ['gallery_candidate', 'adjacent_candidate', 'program'];

    /** What each kind of record is called, in the order the page lists them. */
    public const KINDS = ['gallery' => 'Galleries', 'adjacent' => 'Studios, gardens and workshops', 'program' => 'Art groups and programs'];

    /**
     * What `visit` means for a visitor. A status never says a place is open: the research did not confirm hours with
     * anyone.
     *
     * @var array<string, string>
     */
    public const VISIT = [
        'posted' => 'Hours posted by the gallery',
        'check' => 'Check before you go',
        'appointment' => 'By appointment',
    ];

    /** @return list<array<string, mixed>> */
    public function cards(): array
    {
        return $this->visible()->get()
            ->map(fn (Gallery $g) => $this->card($g))
            ->sortBy([['kind_order', 'asc'], ['name', 'asc']])
            ->map(fn (array $card) => array_diff_key($card, ['kind_order' => 0]))
            ->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function detail(string $slug): ?array
    {
        $g = $this->visible()->where('slug', $slug)->first();
        if ($g === null) {
            return null;
        }

        $sources = [];
        foreach ($g->sources ?? [] as $source) {
            if ($url = ExternalUrl::web($source['url'] ?? null)) {
                $sources[] = ['label' => (string) ($source['label'] ?? 'Source'), 'url' => $url];
            }
        }
        $parent = $g->parent_id ? $this->visible()->whereKey($g->parent_id)->first() : null;
        $parts = $this->visible()->where('parent_id', $g->id)->orderBy('name')->get();

        return [
            ...array_diff_key($this->card($g), ['kind_order' => 0]),
            'pictures' => PlacePicturePresenter::page($g),
            'address' => $g->location !== '' ? $g->location : null,
            'maps_url' => $g->location !== '' && $g->kind !== 'program'
                ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($g->name.', '.$g->location.', '.$g->city.', CA') : null,
            'phone' => $g->show_contact ? $this->text($g->phone) : null,
            'phone_link' => $g->show_contact ? $this->phoneLink($g->phone) : null,
            'email' => $g->show_contact && filter_var($g->email, FILTER_VALIDATE_EMAIL) ? $g->email : null,
            'sources' => $sources,
            'checked_label' => $g->checked_on ? 'Researched '.CarbonImmutable::parse($g->checked_on)->format('F j, Y') : null,
            'needs_check' => $g->needs_check,
            'elsewhere' => $this->elsewhere($g),
            'parent' => $parent ? ['slug' => $parent->slug, 'name' => $parent->name] : null,
            'parts' => $parts->map(fn (Gallery $p) => ['slug' => $p->slug, 'name' => $p->name, 'venue_type' => $p->venue_type])->values()->all(),
        ];
    }

    /** The records a public page may show: not hidden, and in a state that may be shown. */
    private function visible()
    {
        return PlacePicturePresenter::listed(Gallery::query()->with('pictures.media', 'parent.pictures.media')->where('is_hidden', false)->whereIn('state', self::SHOWABLE_STATES));
    }

    /** @return array<string, mixed> */
    private function card(Gallery $g): array
    {
        return [
            'slug' => $g->slug,
            'name' => $g->name,
            'city' => $g->city,
            'area' => $g->area,
            'kind' => $g->kind,
            'kind_order' => array_search($g->kind, array_keys(self::KINDS), true) === false ? 9 : array_search($g->kind, array_keys(self::KINDS), true),
            'venue_type' => $g->venue_type,
            'focus' => $this->text($g->focus),
            'summary' => $this->text($g->summary),
            'hours' => $this->text($g->hours_note),
            'visit' => $g->visit,
            'visit_label' => self::VISIT[$g->visit] ?? self::VISIT['check'],
            'picture' => PlacePicturePresenter::card($g),
        ];
    }

    /** A link to the page that already covers the same place, when there is one. @return array{label: string, route: string, slug: string|null}|null */
    private function elsewhere(Gallery $g): ?array
    {
        return match ($g->elsewhere_kind) {
            'museum' => $g->elsewhere_slug !== '' ? ['label' => 'Also on the Museums page', 'route' => 'museums.show', 'slug' => $g->elsewhere_slug] : null,
            default => null,
        };
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** A tel: link only for a number that has ten digits. */
    private function phoneLink(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) === 10 ? 'tel:+1'.$digits : null;
    }
}
