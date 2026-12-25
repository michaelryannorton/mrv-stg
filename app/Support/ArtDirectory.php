<?php

namespace App\Support;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\Artwork;
use Illuminate\Support\Carbon;

/**
 * What the public Local Arts pages are sent, from the art tables. Pages never receive the models.
 *
 * Who sees what: a hidden record and a picture an artist has sent that nobody has looked at are never sent. A picture
 * that is not approved, and a withheld record, are sent only while the site is private (the invite-only gate, or the
 * local environment). A show is sent only once published, and never an artist's change that is still waiting.
 */
class ArtDirectory
{
    private const NEARBY = 4;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $artworks = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $artists = null;

    public function isPrivate(): bool
    {
        return (bool) config('app.invite_only') || app()->environment('local');
    }

    /** @return list<array<string, mixed>> */
    public function artworkCards(): array
    {
        return array_values(array_map($this->card(...), $this->artworks()));
    }

    /** @return array<string, mixed>|null */
    public function artwork(string $code): ?array
    {
        $artwork = $this->artworks()[$code] ?? null;
        if ($artwork === null) {
            return null;
        }

        $makers = array_values(array_filter(array_map(fn (string $id) => $this->artists()[$id] ?? null, $artwork['artists'])));

        $others = array_filter($this->artworks(), fn (array $other) => $other['code'] !== $code);
        $sameArtist = array_filter($others, fn (array $other) => array_intersect($other['artists'], $artwork['artists']) !== []);

        return [
            'artwork' => [...$artwork, 'artists' => $this->names($artwork['artists'])],
            'makers' => array_map($this->artistCard(...), $makers),
            'sameArtist' => array_values(array_map($this->card(...), array_slice($sameArtist, 0, self::NEARBY))),
            'nearby' => $this->nearby($artwork, array_diff_key($others, $sameArtist)),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function artistCards(): array
    {
        return array_values(array_map($this->artistCard(...), $this->artists()));
    }

    /** @return array<string, mixed>|null */
    public function artist(string $code): ?array
    {
        $artist = $this->artists()[$code] ?? null;
        if ($artist === null) {
            return null;
        }

        $works = $this->worksOf($code);

        $shared = [];
        foreach ($works as $work) {
            foreach (array_diff($work['artists'], [$code]) as $other) {
                if (isset($this->artists()[$other])) {
                    $shared[$other] = ($shared[$other] ?? 0) + 1;
                }
            }
        }
        arsort($shared);

        return [
            'artist' => $this->artistCard($artist) + [
                'website' => $artist['website'],
                'links' => $artist['links'],
                'bio' => $artist['bio'],
                'pictures' => $artist['pictures'],
            ],
            'works' => array_map($this->card(...), $works),
            'shows' => $this->showsOf($code),
            'collaborators' => array_map(
                fn (string $id) => ['code' => $id, 'name' => $this->artists()[$id]['name'], 'shared' => $shared[$id]],
                array_keys($shared),
            ),
        ];
    }

    /**
     * An artist's published shows: those on now or coming (soonest first) and those that have ended (latest first).
     *
     * @return array{current: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    private function showsOf(string $artist): array
    {
        $today = Carbon::now('America/Los_Angeles')->toDateString();

        $shows = ArtShow::query()
            ->where('status', ArtShow::PUBLISHED)
            ->whereHas('artists', fn ($q) => $q->where('code', $artist))
            ->with('artists:artists.id,code,name')
            ->get();
        [$past, $current] = $shows->partition(fn (ArtShow $show) => $show->ends_on !== null && $show->ends_on < $today);

        $send = fn (ArtShow $show) => [
            'id' => $show->id,
            'title' => $show->title,
            'venue' => $show->venue,
            'town' => $show->town,
            'address' => $show->address,
            'dates' => $show->dates(),
            'details' => $show->details,
            'url' => $show->url,
            'coming' => $show->starts_on !== null && $show->starts_on > $today,
            'with' => $this->names(array_values(array_diff($show->artists->pluck('code')->all(), [$artist]))),
        ];

        return [
            'current' => $current->sortBy([['starts_on', 'asc'], ['id', 'asc']])->map($send)->values()->all(),
            'past' => $past->sortBy([['ends_on', 'desc'], ['id', 'desc']])->map($send)->values()->all(),
        ];
    }

    /** @return array<string, array<string, mixed>> the visible artworks by code, in the order they were added */
    private function artworks(): array
    {
        if ($this->artworks !== null) {
            return $this->artworks;
        }

        $this->artworks = [];
        $query = Artwork::query()
            ->with(['artists:artists.id,code', 'pictures.media'])
            ->where('is_hidden', false)
            ->when(! $this->isPrivate(), fn ($q) => $q->where('is_withheld', false)->meetingPictureRule())
            ->orderBy('id');

        foreach ($query->get() as $work) {
            $this->artworks[$work->code] = [
                'code' => $work->code,
                'title' => $work->title,
                'type' => $work->type,
                'subtype' => $work->subtype,
                'town' => $work->town,
                'venue' => $work->venue,
                'address' => $work->address,
                'point' => $work->latitude !== null && $work->longitude !== null ? [$work->latitude, $work->longitude] : null,
                'precision' => $work->latitude !== null ? $work->precision : null,
                'status' => $work->status,
                'statusLabel' => Artwork::STATUSES[$work->status] ?? '',
                'access' => $work->access,
                'accessNotes' => $work->access_notes,
                'setting' => $work->setting,
                'year' => $work->year,
                'materials' => $work->materials,
                'dimensions' => $work->dimensions,
                'description' => (string) $work->description,
                'themes' => $work->themes ?? [],
                'artists' => $work->artists->pluck('code')->all(),
                'credit' => $work->credit,
                'program' => $work->program,
                'commissionedBy' => $work->commissioned_by,
                'hostedBy' => $work->hosted_by,
                'fundedBy' => $work->funded_by,
                'route66' => $work->route66,
                'sources' => $work->sources ?? [],
                'pictures' => $this->shownPictures($work->pictures),
            ];
        }

        return $this->artworks;
    }

    /** @return array<string, array<string, mixed>> */
    private function artists(): array
    {
        if ($this->artists !== null) {
            return $this->artists;
        }

        $this->artists = [];
        $query = Artist::query()
            ->with('pictures.media')
            ->where('is_hidden', false)
            ->when(! $this->isPrivate(), fn ($q) => $q->where('is_withheld', false))
            ->orderBy('id');

        foreach ($query->get() as $artist) {
            $this->artists[$artist->code] = [
                'code' => $artist->code,
                'name' => $artist->name,
                'group' => $artist->is_group,
                'role' => $artist->role,
                'basedIn' => $artist->based_in,
                'memorial' => $artist->is_memorial,
                'website' => $artist->website,
                'links' => $artist->links ?? [],
                'bio' => (string) $artist->bio,
                'pictures' => $this->shownPictures($artist->pictures),
            ];
        }

        return $this->artists;
    }

    /**
     * @param  iterable<ArtPicture>  $pictures
     * @return list<array<string, mixed>>
     */
    private function shownPictures(iterable $pictures): array
    {
        $shown = [];
        foreach ($pictures as $picture) {
            if (! $picture->in_review && ($picture->isShown() || $this->isPrivate())) {
                $shown[] = $picture->forPage();
            }
        }

        return $shown;
    }

    /** @return list<array<string, mixed>> */
    private function worksOf(string $artist): array
    {
        return array_values(array_filter($this->artworks(), fn (array $work) => in_array($artist, $work['artists'], true)));
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, name: string}>
     */
    private function names(array $codes): array
    {
        $names = [];
        foreach ($codes as $code) {
            if (isset($this->artists()[$code])) {
                $names[] = ['code' => $code, 'name' => $this->artists()[$code]['name']];
            }
        }

        return $names;
    }

    /**
     * @param  array<string, mixed>  $artwork
     * @return array<string, mixed> what a card, a table row or a map pin needs
     */
    private function card(array $artwork): array
    {
        $artists = $this->names($artwork['artists']);

        return [
            ...array_intersect_key($artwork, array_flip(['code', 'title', 'type', 'town', 'venue', 'year', 'status', 'statusLabel', 'point', 'precision', 'route66', 'credit'])),
            'artists' => $artists,
            'picture' => $artwork['pictures'][0] ?? null,
            'pictureCount' => count($artwork['pictures']),
            'text' => implode(' ', array_filter([
                $artwork['title'], $artwork['venue'], $artwork['town'], $artwork['type'], $artwork['description'],
                implode(' ', $artwork['themes']), implode(' ', array_column($artists, 'name')), $artwork['credit'], $artwork['program'],
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $artist
     * @return array<string, mixed>
     */
    private function artistCard(array $artist): array
    {
        $works = $this->worksOf($artist['code']);

        return [
            ...array_intersect_key($artist, array_flip(['code', 'name', 'group', 'role', 'basedIn', 'memorial'])),
            'workCount' => count($works),
            'towns' => array_values(array_unique(array_column($works, 'town'))),
            'hasWebsite' => $artist['website'] !== '',
            'picture' => $artist['pictures'][0] ?? null,
        ];
    }

    /**
     * The closest other works, leaving out places known only to the ZIP code.
     *
     * @param  array<string, mixed>  $artwork
     * @param  array<string, array<string, mixed>>  $others
     * @return list<array<string, mixed>>
     */
    private function nearby(array $artwork, array $others): array
    {
        if ($artwork['point'] === null || $artwork['precision'] === 'approximate') {
            return [];
        }

        [$lat, $lon] = $artwork['point'];
        $placed = array_filter($others, fn (array $other) => $other['point'] !== null && $other['precision'] !== 'approximate' && $other['status'] !== 'removed');
        $distance = fn (array $other) => ($other['point'][0] - $lat) ** 2 + (($other['point'][1] - $lon) * cos(deg2rad($lat))) ** 2;
        uasort($placed, fn (array $a, array $b) => $distance($a) <=> $distance($b));

        return array_values(array_map($this->card(...), array_slice($placed, 0, self::NEARBY)));
    }
}
