<?php

namespace App\Support;

use App\Models\HolidaySubmission;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The Holiday Light Tour's places. The organizers keep them in a Google My Map; `holiday:sync` reads the map's KML
 * export, and this class turns it into the list the page shows and keeps the last good copy. The text was typed by the
 * public into a form, so it leaves here as plain text and only http(s) addresses are kept as links.
 */
class HolidayLights
{
    private const SNAPSHOT = 'holiday-lights.json';

    private const KML = 'http://www.opengis.net/kml/2.2';

    /** The labels the form puts in a place's description, and the field each one fills. */
    private const LABELS = [
        'dates and times' => 'hours',
        'date and time' => 'hours',
        'hours' => 'hours',
        'description' => 'about',
        'special features' => 'features',
        'features' => 'features',
        'walk-up friendly' => 'walkUp',
        'anything else' => 'notes',
        'cost' => 'cost',
        'tickets' => 'tickets',
        'photo/video' => 'media',
        'who is putting it on' => 'organizer',
        'organizer' => 'organizer',
        'venue' => 'venue',
        'type' => 'type',
        'indoors or outdoors' => 'setting',
        'ages' => 'ages',
        'radio station' => 'radio',
    ];

    /** Chips shown for the form's own choices, however they were typed. */
    private const FEATURES = ['Music-synced lights', 'Walk-through experience', 'Inflatable decorations', 'Themed scenes'];

    /** Fields a place may not have: a map entry never gives them, and a saved copy may be older than a field. */
    private const BLANK = [
        'address' => '', 'venue' => '', 'type' => '', 'organizer' => '', 'setting' => '', 'ages' => '', 'radio' => '', 'links' => [],
    ];

    /** Rough centres, to say which valley a pin is in. */
    private const AREAS = ['Victor Valley' => [34.50, -117.35], 'Pahrump Valley' => [36.21, -115.98]];

    public static function mapUrl(): string
    {
        return 'https://www.google.com/maps/d/viewer?mid='.config('services.holiday_lights.map_id');
    }

    public static function exportUrl(): string
    {
        return 'https://www.google.com/maps/d/kml?forcekml=1&mid='.config('services.holiday_lights.map_id');
    }

    /** @return array{fetchedAt: ?string, places: list<array<string, mixed>>} */
    public function snapshot(): array
    {
        $saved = json_decode((string) Storage::disk('local')->get(self::SNAPSHOT), true);

        return is_array($saved) && isset($saved['places']) ? $saved : ['fetchedAt' => null, 'places' => []];
    }

    /**
     * What the page shows: the map's places and the published signups together, without anything that has ended. A map
     * place that is the same spot as a signup is left out, so a listing entered in both is shown once.
     *
     * @return list<array<string, mixed>>
     */
    public function places(): array
    {
        $today = now('America/Los_Angeles')->toDateString();

        $signups = HolidaySubmission::where('status', HolidaySubmission::PUBLISHED)->whereIn('kind', ['display', 'event'])
            ->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('id')->get();

        $listed = $signups->map(fn (HolidaySubmission $s) => $this->listing($s))->all();
        $mapped = array_filter($this->snapshot()['places'], fn (array $place) => ! $this->alreadyListed($place, $listed));
        $mapped = array_map(fn (array $place) => $place + self::BLANK, $mapped);

        // An event ends on its last date, or its only one; a display only when it says when it ends.
        $ended = $signups->filter(function (HolidaySubmission $s) use ($today) {
            $end = $s->value('last_date') ?: ($s->kind === 'event' ? $s->value('first_date') : '');

            return $end !== '' && $end < $today;
        })->map(fn (HolidaySubmission $s) => "signup-{$s->id}")->all();

        return [...array_values(array_filter($listed, fn (array $p) => ! in_array($p['id'], $ended, true))), ...array_values($mapped)];
    }

    /** A published signup as a place. Only these fields leave: never the sender's name or email. @return array<string, mixed> */
    private function listing(HolidaySubmission $s): array
    {
        $point = [(float) $s->latitude, (float) $s->longitude];
        $day = fn (string $key) => $s->value($key) !== '' ? Carbon::parse($s->value($key))->format('M j') : '';
        $dates = implode(' – ', array_unique(array_filter([$day('first_date'), $day('last_date')])));

        $features = array_values(array_filter([...(array) ($s->data['features'] ?? []), $s->value('features_other')]));
        $links = [];
        foreach (preg_split('/\s+/', $s->value('links'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (($url = ExternalUrl::web($word)) !== null && count($links) < 5) {
                $links[] = ['url' => $url, 'label' => preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST))];
            }
        }

        return [
            'id' => "signup-{$s->id}",
            'name' => $s->value('title'),
            'kind' => $s->kind,
            'town' => $s->value('town') === 'Other' ? $s->value('town_other') : $s->value('town'),
            'area' => $this->area($point),
            'point' => $point,
            'hours' => implode(' · ', array_filter([$dates, $s->value('hours')])),
            'about' => $s->value('about'),
            'notes' => $s->value('notes'),
            'features' => $features,
            'walkUp' => ['yes' => 'Yes', 'some' => 'Some areas are accessible', 'no' => 'No'][$s->value('walk_up')] ?? '',
            'cost' => $s->value('cost'),
            'tickets' => ExternalUrl::web($s->value('ticket_url')),
            'media' => ExternalUrl::web($s->value('photo_url')),
            'address' => $s->value('address'),
            'venue' => $s->value('venue'),
            'type' => $s->value('event_type') === 'Other' ? $s->value('event_type_other') : $s->value('event_type'),
            'organizer' => $s->value('organizer'),
            'setting' => $s->value('setting'),
            'ages' => $s->value('ages'),
            'radio' => $s->value('radio'),
            'links' => $links,
        ];
    }

    /**
     * @param  array<string, mixed>  $place
     * @param  list<array<string, mixed>>  $listed
     */
    private function alreadyListed(array $place, array $listed): bool
    {
        $plain = fn (string $name) => preg_replace('/[^a-z0-9]/', '', mb_strtolower($name));

        foreach ($listed as $other) {
            $metres = 111_320 * hypot($place['point'][0] - $other['point'][0], ($place['point'][1] - $other['point'][1]) * cos(deg2rad($place['point'][0])));
            // Almost the same spot, or the same name nearby (two maps rarely put one house on exactly the same point).
            if ($metres <= 15 || ($metres <= 300 && $plain($place['name']) === $plain($other['name']))) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array<string, mixed>>  $places */
    public function store(array $places): void
    {
        $json = json_encode(['fetchedAt' => now()->toIso8601String(), 'places' => $places], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        // Written aside and renamed, so a visitor never reads half a file.
        Storage::disk('local')->put(self::SNAPSHOT.'.new', $json);
        Storage::disk('local')->move(self::SNAPSHOT.'.new', self::SNAPSHOT);
    }

    /**
     * The places in a KML export. Anything that is not a KML document gives an empty list.
     *
     * @return list<array<string, mixed>>
     */
    public function parse(string $kml): array
    {
        if ($kml === '' || stripos($kml, '<!DOCTYPE') !== false) {
            return [];
        }

        $document = new DOMDocument;
        if (! @$document->loadXML($kml, LIBXML_NONET)) {
            return [];
        }
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('k', self::KML);

        $places = [];
        foreach ($xpath->query('//k:Placemark') as $mark) {
            $point = $this->point((string) $xpath->evaluate('string(k:Point/k:coordinates)', $mark));
            $name = $this->oneLine($xpath->evaluate('string(k:name)', $mark));
            if ($point === null || $name === '') {
                continue;
            }
            $layer = $mark->parentNode instanceof DOMElement ? $this->oneLine($xpath->evaluate('string(k:name)', $mark->parentNode)) : '';

            $places[] = [
                'id' => substr(sha1($name.'|'.implode(',', $point)), 0, 10),
                'name' => $name,
                'kind' => preg_match('/events?$/i', $layer) ? 'event' : 'display',
                'town' => trim((string) preg_replace('/\s*(displays?|events?)$/i', '', $layer)),
                'area' => $this->area($point),
                'point' => $point,
                ...$this->details((string) $xpath->evaluate('string(k:description)', $mark)),
            ];
        }

        return $places;
    }

    /** @return array{0: float, 1: float}|null latitude, longitude */
    private function point(string $coordinates): ?array
    {
        $parts = explode(',', trim($coordinates));
        if (count($parts) < 2 || ! is_numeric($parts[0]) || ! is_numeric($parts[1])) {
            return null;
        }

        return [round((float) $parts[1], 6), round((float) $parts[0], 6)];
    }

    /** @param  array{0: float, 1: float}  $point */
    private function area(array $point): string
    {
        foreach (self::AREAS as $name => [$lat, $lon]) {
            $miles = hypot(($point[0] - $lat) * 69.0, ($point[1] - $lon) * 69.0 * cos(deg2rad($lat)));
            if ($miles <= 60) {
                return $name;
            }
        }

        return 'Elsewhere';
    }

    private function oneLine(string $value): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $value));
    }

    /** @return array<string, mixed> */
    private function details(string $html): array
    {
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $labels = implode('|', array_map(fn (string $label) => preg_quote($label, '/'), array_keys(self::LABELS)));
        // A label counts only at the start, on a new line, after the dash the form joins answers with, or after a full stop.
        $pieces = preg_split('/(?:^|\n|\s—\s|(?<=[.!?])\s)\s*('.$labels.'):/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        $found = ['about' => [$pieces[0]]];
        for ($i = 1; $i < count($pieces); $i += 2) {
            $found[self::LABELS[mb_strtolower($pieces[$i])]][] = $pieces[$i + 1];
        }
        $field = fn (string $key) => trim(implode("\n", array_filter(array_map(
            fn (string $piece) => trim($piece, " \t\n\r\u{00A0}—"),
            $found[$key] ?? [],
        ))));

        $about = $field('about');
        $notes = $field('notes');
        $chips = [];

        // The older answers read "chosen features — free text".
        $parts = preg_split('/\s+—\s+/u', $about) ?: [$about];
        if (count($parts) > 1 && ($this->chips($parts[0]) !== [] || str_starts_with($parts[0], 'Miscellaneous'))) {
            $chips = $this->listed(array_shift($parts));
        } elseif (count($parts) === 1 && $this->onlyChoices($parts[0])) {
            $chips = $this->listed(array_shift($parts));
        }
        $about = implode("\n", $parts);

        // "Special features: Inflatable decorations. And you can also …": the first sentence is the list.
        $features = $field('features');
        if ($features !== '') {
            [$list, $rest] = array_pad(preg_split('/\.\s+|\n/u', $features, 2) ?: [$features], 2, '');
            $chips = [...$chips, ...$this->listed(rtrim($list, '.'))];
            $notes = trim($rest."\n".$notes);
        }

        $media = ExternalUrl::web($field('media'));

        return [
            'hours' => $this->oneLine($field('hours')),
            'about' => $about,
            'notes' => $notes,
            'features' => array_values(array_unique($chips)),
            'walkUp' => rtrim($this->oneLine($field('walkUp')), '. '),
            'cost' => $this->oneLine($field('cost')),
            'tickets' => ExternalUrl::web($this->oneLine($field('tickets'))),
            'media' => $media,
            'venue' => $this->oneLine($field('venue')),
            'type' => $this->oneLine($field('type')),
            'organizer' => $this->oneLine($field('organizer')),
            'setting' => $this->oneLine($field('setting')),
            'ages' => $this->oneLine($field('ages')),
            'radio' => $this->oneLine($field('radio')),
        ];
    }

    /** @return list<string> The form's own choices that appear in the text. */
    private function chips(string $text): array
    {
        return array_values(array_filter(self::FEATURES, fn (string $feature) => stripos($text, $feature) !== false));
    }

    /** True when the answer is nothing but the form's own choices. */
    private function onlyChoices(string $text): bool
    {
        $items = array_map($this->oneLine(...), explode(',', mb_strtolower($text)));

        return array_diff($items, array_map(mb_strtolower(...), self::FEATURES)) === [];
    }

    /** @return list<string> A comma-separated answer as chips; brackets are the form's examples and are dropped. */
    private function listed(string $text): array
    {
        $chips = [];
        foreach (explode(',', (string) preg_replace('/\([^)]*\)/u', '', $text)) as $item) {
            $item = $this->oneLine($item);
            $known = $this->chips($item);
            $item = $known[0] ?? mb_strtoupper(mb_substr($item, 0, 1)).mb_substr($item, 1);
            if ($item !== '' && mb_strlen($item) <= 60) {
                $chips[] = $item;
            }
        }

        return $chips;
    }
}
