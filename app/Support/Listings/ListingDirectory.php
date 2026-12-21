<?php

namespace App\Support\Listings;

use App\Models\Listing;
use App\Support\ExternalUrl;
use Carbon\CarbonImmutable;

/**
 * The one way listing records reach a public page: a fixed list of fields. Internal notes, the research block, map
 * points, the record id and account details are never part of it. Text is plain and the page escapes it; addresses of
 * outside pages pass through ExternalUrl.
 */
class ListingDirectory
{
    /**
     * What a visit_mode means for a visitor: a label, how open it is (`tier`, the order cards are listed in) and
     * `warn` for the ones whose card carries a notice.
     *
     * @var array<string, array{label: string, tier: int, warn: bool}>
     */
    public const VISIT_MODES = [
        'walk_in' => ['label' => 'Walk-in', 'tier' => 1, 'warn' => false],
        'walk_in_conditional' => ['label' => 'Walk-in, with conditions', 'tier' => 2, 'warn' => false],
        'park_entry' => ['label' => 'Inside a park', 'tier' => 2, 'warn' => false],
        'park_entry_conditional' => ['label' => 'In a park, access not confirmed', 'tier' => 3, 'warn' => true],
        'seasonal' => ['label' => 'Seasonal', 'tier' => 2, 'warn' => false],
        'volunteer_staffed' => ['label' => 'Volunteer staffed, hours vary', 'tier' => 3, 'warn' => true],
        'scheduled_or_reservation' => ['label' => 'Set dates or by appointment', 'tier' => 3, 'warn' => true],
        'reservation_only' => ['label' => 'Reservation only', 'tier' => 4, 'warn' => true],
        'event_only' => ['label' => 'Special events only', 'tier' => 4, 'warn' => true],
        'unknown' => ['label' => 'Hours not confirmed', 'tier' => 5, 'warn' => true],
        'closed_pending_reopening' => ['label' => 'Closed, no reopening date', 'tier' => 6, 'warn' => true],
        'base_access_required' => ['label' => 'Not open to the general public', 'tier' => 6, 'warn' => true],
    ];

    public const TOPICS = [
        'history' => 'History and heritage',
        'transport' => 'Trains, roads and transportation',
        'aviation' => 'Aviation and science',
        'nature' => 'Nature and visitor centers',
        'art' => 'Art',
    ];

    /** The filter on the cards: how a visitor can get in, from the visit mode's tier. */
    public const ACCESS = [
        'walk_in' => 'Walk in',
        'call_ahead' => 'Call ahead or reserve',
        'limited' => 'Closed, restricted or not confirmed',
    ];

    /** @return list<array<string, mixed>> */
    public function cards(string $collection): array
    {
        return Listing::where('collection', $collection)->where('is_hidden', false)->get()
            ->map(fn (Listing $l) => $this->card($l))
            ->sortBy([['tier', 'asc'], ['name', 'asc']])
            ->map(fn (array $card) => array_diff_key($card, ['tier' => 0]))
            ->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function detail(string $collection, string $slug): ?array
    {
        $l = Listing::where('collection', $collection)->where('slug', $slug)->where('is_hidden', false)->first();

        return $l ? $this->detailOf($l) : null;
    }

    /** @return array<string, mixed> */
    private function card(Listing $l): array
    {
        $mode = $this->mode($l);

        return [
            'slug' => $l->slug,
            'name' => $l->name,
            'community' => $l->community,
            'category' => $l->category,
            'topic' => $l->topic,
            'topic_label' => self::TOPICS[$l->topic] ?? '',
            'summary' => $this->summary($l),
            'visit_mode' => $l->visit_mode,
            'visit_label' => $mode['label'],
            'access' => $mode['tier'] <= 2 ? 'walk_in' : ($mode['tier'] <= 4 ? 'call_ahead' : 'limited'),
            'notice' => $this->notice($l, $mode),
            'cost' => $this->cost($l),
            'hours' => $l->hours !== '' ? self::readableHours($l->hours) : null,
            'tier' => $mode['tier'],
        ];
    }

    /** @return array<string, mixed> */
    private function detailOf(Listing $l): array
    {
        $mode = $this->mode($l);
        $card = array_diff_key($this->card($l), ['tier' => 0]);

        $sources = [];
        foreach ($l->sources ?? [] as $source) {
            if ($url = ExternalUrl::web($source['url'] ?? null)) {
                $sources[] = ['label' => (string) ($source['label'] ?? $url), 'url' => $url];
            }
        }

        $extras = [];
        foreach ($l->extras ?? [] as $extra) {
            if (($extra['text'] ?? '') !== '') {
                $extras[] = ['label' => (string) $extra['label'], 'text' => (string) $extra['text']];
            }
        }

        return $card + [
            'highlights' => $l->highlights !== '' ? $l->highlights : null,
            'operator' => $l->operator !== '' ? $l->operator : null,
            'alternate_names' => array_values(array_filter($l->alternate_names ?? [])),
            'address' => $l->street_address !== '' ? $l->street_address : null,
            // A map search is offered only where a visitor can walk in.
            'maps_url' => $l->street_address !== '' && in_array($l->visit_mode, ['walk_in', 'walk_in_conditional', 'park_entry', 'seasonal', 'volunteer_staffed'], true)
                ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($l->name.', '.$l->street_address.', '.$l->community.', CA')
                : null,
            'phone' => $this->phone($l->phone),
            'phone_link' => $this->phoneLink($l->phone),
            'email' => filter_var($l->email, FILTER_VALIDATE_EMAIL) ? $l->email : null,
            'admission' => $this->admissionRows($l),
            'visit_notes' => $l->visit_notes ?: null,
            'extras' => $extras,
            'needs_check' => $l->needs_check,
            'sources' => $sources,
            'checked_label' => $l->checked_on ? 'Researched '.CarbonImmutable::parse($l->checked_on)->format('F j, Y') : null,
            'restricted' => $mode['tier'] >= 6,
        ];
    }

    /** Times written 16:00 are shown as 4 p.m. (noon for 12:00, a.m. for the morning); the words around them are left as they are. */
    public static function readableHours(string $hours): string
    {
        return preg_replace_callback('/\b([01]\d|2[0-3]):([0-5]\d)\b/', function (array $m) {
            $h = (int) $m[1];
            $min = $m[2] === '00' ? '' : ':'.$m[2];
            if ($h === 12 && $min === '') {
                return 'noon';
            }

            return ($h % 12 === 0 ? 12 : $h % 12).$min.' '.($h < 12 ? 'a.m.' : 'p.m.');
        }, $hours) ?? $hours;
    }

    /** @return array{label: string, tier: int, warn: bool} */
    private function mode(Listing $l): array
    {
        return self::VISIT_MODES[$l->visit_mode] ?? self::VISIT_MODES['unknown'];
    }

    private function summary(Listing $l): string
    {
        return $l->summary !== '' ? $l->summary : trim($l->category.' in '.$l->community.'.');
    }

    /** One line on the card for a place a visitor could not just turn up at. */
    private function notice(Listing $l, array $mode): ?string
    {
        if ($mode['warn']) {
            return $mode['label'];
        }

        return $l->needs_check ? 'Details not confirmed' : null;
    }

    /** Free means a free adult ticket; no figure means unknown, never free. */
    private function cost(Listing $l): string
    {
        return match ($l->admission_kind) {
            'free' => 'Free',
            'paid' => $l->adult_usd !== null ? '$'.rtrim(rtrim(number_format($l->adult_usd, 2), '0'), '.').' adult' : 'Admission charged',
            'park_fee' => 'Park fee may apply',
            default => 'Not confirmed',
        };
    }

    /** @return list<array{who: string, price: string, note: string}> */
    private function admissionRows(Listing $l): array
    {
        $rows = [];
        foreach ($l->admission ?? [] as $row) {
            $usd = $row['usd'] ?? null;
            $rows[] = [
                'who' => (string) ($row['who'] ?? ''),
                'price' => $usd === null ? 'Not confirmed' : ((float) $usd === 0.0 ? 'Free' : '$'.rtrim(rtrim(number_format((float) $usd, 2), '0'), '.')),
                'note' => (string) ($row['note'] ?? ''),
            ];
        }

        return $rows;
    }

    private function phone(string $phone): ?string
    {
        return trim($phone) !== '' ? trim($phone) : null;
    }

    /** A tel: link only for a number that has ten digits. */
    private function phoneLink(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) === 10 ? 'tel:+1'.$digits : null;
    }
}
