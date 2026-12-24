<?php

namespace App\Console\Commands;

use App\Models\Outing;
use App\Support\Collections\ImportedRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the outings of resources/data/outdoors/outings.json (built by scripts/recreation-corpus/build_seed.py in the
 * project folder from the intern's research) to the outings table. It only adds: a record whose research id is already
 * there is left exactly as it is, so running it again does not undo an edit. Records outside the first public set
 * (Local and Nearby, not on hold) are added hidden. A record on hold is added hidden and stays hidden.
 */
class ImportOutings extends Command
{
    protected $signature = 'outings:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read another JSON file instead of resources/data/outdoors/outings.json}';

    protected $description = 'Add the outdoor recreation records that the app does not have yet';

    public function handle(): int
    {
        $file = $this->option('file') ?: resource_path('data/outdoors/outings.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($rows) || $rows === []) {
            $this->error("No records could be read from {$file}.");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $have = Outing::pluck('id', 'source_id');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['source_id'])));

        if (! $dry) {
            DB::transaction(function () use ($new, $have) {
                foreach ($new as $row) {
                    $have[$row['source_id']] = Outing::create($this->stamped($row))->id;
                }
                // Parents second: a child can come before its parent in the file.
                foreach ($new as $row) {
                    if ($row['parent'] && $have->has($row['parent'])) {
                        Outing::whereKey($have[$row['source_id']])->update(['parent_id' => $have[$row['parent']]]);
                    }
                }
            });
        }

        $public = count(array_filter($new, fn (array $row) => $row['public']));
        $this->info(($dry ? 'Would add ' : 'Added ').count($new)." records, all In progress and not shown ({$public} marked to show in the research file, ".(count($new) - $public).' marked hidden). '
            .(count($rows) - count($new)).' were already there.');
        if ($dry) {
            $this->line('Nothing was written.');
        }

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function stamped(array $row): array
    {
        $record = $this->record($row);
        $shown = (bool) $record['research_shown'];
        unset($record['research_shown']);

        return ImportedRecord::stamp($record, $shown);
    }

    /** The rows of a research file, or null when it cannot be read (used by `collections:update`). @return list<array<string, mixed>>|null */
    public function rowsFrom(?string $file = null): ?array
    {
        $file ??= resource_path('data/outdoors/outings.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($rows) && $rows !== [] ? $rows : null;
    }

    /** The columns a research row would write, without the review bookkeeping. @param array<string, mixed> $row @return array<string, mixed> */
    public function recordFor(array $row): array
    {
        $record = $this->record($row);
        unset($record['research_shown']);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function record(array $row): array
    {
        return [
            'source_id' => $row['source_id'],
            'slug' => $row['slug'],
            'name' => $row['name'],
            'locality' => $row['locality'],
            'region' => $row['region'],
            'reach' => $row['reach'],
            'kind' => $row['kind'],
            'activities' => $row['activities'],
            'access' => $row['access'],
            'summary' => $row['summary'] !== '' ? $row['summary'] : null,
            'research_note' => $row['research_note'],
            'access_note' => $row['access_note'] !== '' ? $row['access_note'] : null,
            'miles' => $row['miles'],
            'distance_basis' => $row['distance_basis'],
            'effort' => $row['effort'],
            'gain_ft' => $row['gain_ft'],
            'related' => $row['related'],
            'map_search' => $row['map_search'],
            'location_hint' => $row['location_hint'],
            'cost_note' => $row['cost_note'],
            'how_to_participate' => $row['how_to_participate'] !== '' ? $row['how_to_participate'] : null,
            'access_detail' => $row['access_detail'] !== '' ? $row['access_detail'] : null,
            'sources' => $row['sources'],
            'needs_check' => true,
            'checked_on' => $row['reviewed_on'] ?: null,
            'latitude' => $row['point'][0] ?? null,
            'longitude' => $row['point'][1] ?? null,
            // The record starts In progress and not shown; the file's answer is kept for the review (a held record is never shown).
            'research_shown' => $row['public'] && $row['access'] !== 'hold',
        ];
    }
}
