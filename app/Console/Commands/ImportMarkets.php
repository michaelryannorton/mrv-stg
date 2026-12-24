<?php

namespace App\Console\Commands;

use App\Models\Market;
use App\Support\Collections\ImportedRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Copies the farmers markets from the weather database (or a saved response of its endpoint) into the app. It only adds:
 * a market whose slug is already there is left exactly as it is, so running it again does not undo an edit.
 */
class ImportMarkets extends Command
{
    protected $signature = 'markets:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read a saved JSON response instead of the weather database}';

    protected $description = 'Add the farmers markets that the app does not have yet';

    private const JSON_COLUMNS = [
        'best_for', 'schedule_periods', 'product_categories', 'assistance_programs', 'payment_methods', 'features',
        'social_accounts', 'sources', 'data_notes',
    ];

    /**
     * Research notes that visitors were reading, and what the card says instead: slug => field => [old, new].
     * A line is replaced only while it is still word for word the old one. The old one is kept for staff.
     */
    private const REWORDED = [
        'phelan-certified-farmers-market' => [
            'check_note' => [
                'County listings describe Apr–Nov and Nov–Mar periods, producing a November overlap in the published wording. Store the exact official wording or clarify the transition date with the operator before launch.',
                'Closing time is 6 PM in warmer months and 5 PM in cooler months, and listings differ on when it changes in November',
            ],
        ],
        'wrightwood-certified-farmers-market' => [
            'check_note' => [
                "The county's current directory and older/local market materials contain differing seasonal hour ranges. Use the county schedule provisionally, but confirm directly with the market before publishing exact winter hours.",
                'Listings differ on the seasonal hours, especially in winter',
            ],
        ],
        'barstows-high-desert-farmers-market' => [
            'check_note' => [
                'Sources disagree on hours and season — do not publish specific times until confirmed.',
                'Listings disagree on which months the market runs and whether it closes at 1:30 or 2 PM',
            ],
            'schedule_text' => [
                'Tuesdays · current sources conflict on season and closing time',
                'Tuesdays · season and closing time not confirmed',
            ],
        ],
        'rim-of-the-world-farmers-market' => [
            'check_note' => [
                "Current sources disagree: county listing says roughly Apr–Oct and 10 AM–2 PM; operator/current community calendars indicate 10 AM–3 PM and dates extending beyond the county's published window. Use 10–3 provisionally, but confirm season endpoints.",
                'Listings disagree on the season dates and on whether the market closes at 2 or 3 PM',
            ],
            'schedule_text' => [
                'Sundays · 10 AM–3 PM · season dates require final confirmation',
                'Sundays · 10 AM–3 PM · season dates not confirmed',
            ],
        ],
        'twin-peaks-farmers-market' => [
            'check_note' => [
                'Current local calendar is more specific/recent at 2–6:30 PM, while state-filed information lists 2–7 PM. Confirm the practical closing time before launch.',
                'Listings give different closing times, 6:30 or 7 PM',
            ],
        ],
        'tudor-house-market-and-music' => [
            'check_note' => [
                'Not verified as a California Certified Farmers Market — display separately from certified markets or label clearly as a community market / music event.',
                'This is a community market with music. We have not confirmed that it is a state-certified farmers market',
            ],
            'schedule_text' => [
                'Wednesdays · 3–7 PM · current 2026 local calendar',
                'Wednesdays · 3–7 PM',
            ],
        ],
    ];

    public function handle(): int
    {
        $rows = $this->rows();
        if ($rows === null) {
            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $have = Market::pluck('id', 'slug');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['slug'])));
        // A new record starts In progress and not shown; the research file's own answer (status active) is kept in research_shown.
        $records = array_map(fn (array $row) => ImportedRecord::stamp($this->reword($this->record($row)), ($row['status'] ?? 'active') === 'active'), $new);

        if (! $dry) {
            DB::transaction(fn () => array_map(fn (array $record) => Market::create($record), $records));
        }

        $flagged = count(array_filter($records, fn (array $r) => $r['needs_check']));
        $located = count(array_filter($records, fn (array $r) => $r['latitude'] !== null));
        $this->info(($dry ? 'Would add ' : 'Added ').count($records)." markets, all In progress and not shown ({$flagged} flagged, {$located} with a map point). "
            .(count($rows) - count($records)).' were already there.');
        foreach ($records as $record) {
            // A flag reason that differs from the one rewritten here is shown, so that someone reads it.
            $unread = $record['needs_check'] && $record['check_note'] !== (self::REWORDED[$record['slug']]['check_note'][1] ?? null);
            $this->line("  {$record['city']}: {$record['name']}".($unread ? " (visitors will read: {$record['check_note']})" : ''));
        }
        if ($dry) {
            $this->line('Nothing was written.');
        }

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>>|null */
    private function rows(): ?array
    {
        if ($file = $this->option('file')) {
            $rows = is_file($file) ? json_decode(file_get_contents($file), true) : null;
            if (! is_array($rows) || $rows === []) {
                $this->error("No markets could be read from {$file}.");

                return null;
            }
        } else {
            $rows = DB::connection('weather')->table('farmers_markets')->get()->map(fn (object $row) => (array) $row)->all();
        }

        return array_map(function (array $row) {
            foreach (self::JSON_COLUMNS as $column) {
                if (is_string($row[$column] ?? null)) {
                    $row[$column] = json_decode($row[$column], true);
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function record(array $row): array
    {
        $notes = $row['data_notes'] ?? [];
        $flagged = ! empty($row['verification_status']) && $row['verification_status'] !== 'verified';

        $programs = [];
        foreach ($row['assistance_programs'] ?? [] as $program) {
            $key = match (true) {
                (bool) preg_match('/ebt|calfresh|snap/i', $program['program']) => 'ebt',
                (bool) preg_match('/market match/i', $program['program']) => 'market_match',
                (bool) preg_match('/wic/i', $program['program']) => 'senior_wic',
                default => null,
            };
            if ($key !== null) {
                // The same test the card used for its EBT badge.
                $programs[$key] = preg_match('/accept|particip/i', (string) $program['status']) ? 'yes' : 'unconfirmed';
            }
        }

        $seasons = [];
        $closed = [];
        foreach ($row['schedule_periods'] ?? [] as $period) {
            $kind = match ($period['schedule_type'] ?? '') {
                'year_round' => 'all_year',
                'annual_season' => 'yearly',
                'specific_dates' => 'dated',
                default => 'open',
            };
            $monthDay = fn (string $end) => sprintf('%02d-%02d', $period["{$end}_month"], $period["{$end}_day"]);
            $seasons[] = [
                'kind' => $kind,
                'label' => $period['label'] ?? '',
                'from' => match ($kind) {
                    'yearly' => $monthDay('start'), 'dated' => $period['start_date'], default => null,
                },
                'to' => match ($kind) {
                    'yearly' => $monthDay('end'), 'dated' => $period['end_date'], default => null,
                },
                'days' => array_map(fn (array $d) => ['day' => $d['day'], 'opens' => $d['opens'], 'closes' => $d['closes']], $period['days'] ?? []),
            ];
            foreach ($period['exceptions'] ?? [] as $exception) {
                if (($exception['type'] ?? '') === 'closed') {
                    $closed[] = $exception['date'];
                }
            }
        }

        return [
            'slug' => $row['slug'],
            'name' => $row['name'],
            'city' => $row['city'],
            'region' => $row['region'],
            'venue_name' => (string) ($row['venue_name'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'latitude' => isset($row['latitude']) ? (float) $row['latitude'] : null,
            'longitude' => isset($row['longitude']) ? (float) $row['longitude'] : null,
            'description' => (string) ($row['description_short'] ?? ''),
            'why_visit' => $row['why_visit'] ?? null,
            'location_notes' => (string) ($row['location_notes'] ?? ''),
            'parking_notes' => (string) ($row['parking_notes'] ?? ''),
            // The line visitors read today is kept as it is.
            'schedule_text' => (string) ($row['schedule_summary'] ?? ''),
            'seasons' => $seasons,
            'closed_dates' => $closed,
            'needs_check' => $flagged,
            // A flagged card with no reason written showed its first data note.
            'check_note' => (string) ($row['status_note'] ?: ($flagged ? ($notes[0] ?? '') : '')),
            'checked_on' => $row['last_verified_at'] ?? null,
            'products' => $row['product_categories'] ?? [],
            'programs' => $programs,
            'website' => (string) ($row['official_url'] ?? ''),
            'links' => array_map(fn (array $s) => ['platform' => $s['platform'], 'url' => $s['url']], $row['social_accounts'] ?? []),
            'phone' => (string) ($row['contact_phone'] ?? ''),
            'email' => (string) ($row['contact_email'] ?? ''),
            'operator_name' => (string) ($row['operator_name'] ?? ''),
            'internal_notes' => implode("\n", $notes),
            'sources' => $row['sources'] ?? [],
            'imported' => $row,
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function reword(array $record): array
    {
        foreach (self::REWORDED[$record['slug']] ?? [] as $field => [$old, $new]) {
            if ($record[$field] !== $old) {
                continue;
            }
            $record[$field] = $new;
            if (! str_contains($record['internal_notes'], $old)) {
                $record['internal_notes'] = trim($record['internal_notes']."\n".$old);
            }
            // Where the season dates are unconfirmed, the card must not say when the season opens.
            if ($field === 'schedule_text' && str_contains($new, 'not confirmed')) {
                $record['seasons'] = array_map(fn (array $s) => [...$s, 'kind' => 'open', 'from' => null, 'to' => null], $record['seasons']);
            }
        }

        return $record;
    }
}
