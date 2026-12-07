<?php

namespace App\Support;

/**
 * The data of the Local Arts pages, from resources/data/public-art (made by the project's
 * scripts/docs/export_art_data.py from the research workbook). A first draft: these files will be
 * replaced by database tables when the dashboard editing is built.
 *
 * Permission: a picture that is not approved, and any artwork or artist listed in withheld.json, is
 * sent to a page only while the site is private (the invite-only gate, or the local environment).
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

        $works = array_values(array_filter(array_map(fn (string $id) => $this->artworks()[$id] ?? null, $artist['works'])));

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
            'artist' => $this->artistCard($artist) + ['website' => $artist['website']],
            'works' => array_map($this->card(...), $works),
            'collaborators' => array_map(
                fn (string $id) => ['code' => $id, 'name' => $this->artists()[$id]['name'], 'shared' => $shared[$id]],
                array_keys($shared),
            ),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function artworks(): array
    {
        return $this->artworks ??= array_map(
            fn (array $artwork) => $this->isPrivate()
                ? $artwork
                : [...$artwork, 'pictures' => array_values(array_filter($artwork['pictures'], fn (array $picture) => $picture['approved']))],
            $this->load('artworks'),
        );
    }

    /** @return array<string, array<string, mixed>> */
    private function artists(): array
    {
        return $this->artists ??= $this->load('artists');
    }

    /** @return array<string, array<string, mixed>> the records by code, without withheld ones when the site is public */
    private function load(string $name): array
    {
        $records = $this->read($name);
        $withheld = $this->isPrivate() ? [] : $this->read('withheld')[$name];

        return array_column(array_filter($records, fn (array $record) => ! in_array($record['code'], $withheld, true)), null, 'code');
    }

    /** @return array<mixed> */
    protected function read(string $name): array
    {
        return json_decode(file_get_contents(resource_path("data/public-art/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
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
        $works = array_values(array_filter(array_map(fn (string $id) => $this->artworks()[$id] ?? null, $artist['works'])));

        return [
            ...array_intersect_key($artist, array_flip(['code', 'name', 'group', 'role', 'basedIn', 'memorial'])),
            'workCount' => count($works),
            'towns' => array_values(array_unique(array_column($works, 'town'))),
            'hasWebsite' => $artist['website'] !== '',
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
