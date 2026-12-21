<?php

namespace App\Console\Commands;

use App\Models\Listing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the museums of resources/data/museums/museums.json (built by scripts/museum-corpus/build_seed.py in the project
 * folder from the intern's research) to the listings table. It only adds: a museum whose research id is already there
 * is left exactly as it is, so running it again does not undo an edit.
 */
class ImportMuseums extends Command
{
    protected $signature = 'museums:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read another JSON file instead of resources/data/museums/museums.json}';

    protected $description = 'Add the museums that the app does not have yet';

    public function handle(): int
    {
        $file = $this->option('file') ?: resource_path('data/museums/museums.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($rows) || $rows === []) {
            $this->error("No museums could be read from {$file}.");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $have = Listing::where('collection', Listing::MUSEUMS)->pluck('id', 'source_id');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['id'])));
        $records = array_map(fn (array $row) => $this->record($row), $new);

        if (! $dry) {
            DB::transaction(fn () => array_map(fn (array $record) => Listing::create($record), $records));
        }

        $flagged = count(array_filter($records, fn (array $r) => $r['needs_check']));
        $this->info(($dry ? 'Would add ' : 'Added ').count($records)." museums ({$flagged} flagged as not confirmed). "
            .(count($rows) - count($records)).' were already there.');
        if ($dry) {
            $this->line('Nothing was written.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function record(array $row): array
    {
        return [
            'collection' => Listing::MUSEUMS,
            'slug' => $row['slug'],
            'source_id' => $row['id'],
            'name' => $row['name'],
            'community' => $row['community'],
            'category' => $row['category'],
            'topic' => $row['topic'],
            'summary' => $row['summary'],
            'highlights' => $row['highlights'],
            'street_address' => $row['street_address'],
            'operator' => $row['operator'],
            'alternate_names' => $row['alternate_names'],
            'visit_mode' => $row['visit_mode'],
            'hours' => $row['hours'],
            'admission_kind' => $row['admission_kind'] ?: 'unknown',
            'adult_usd' => $row['adult_usd'],
            'admission' => $row['admission'],
            'phone' => $row['phone'],
            'email' => $row['email'],
            'visit_notes' => $row['visit_notes'],
            'extras' => $row['extras'],
            'needs_check' => (bool) $row['needs_check'],
            'checked_on' => $row['checked_on'],
            'sources' => $row['sources'],
            'latitude' => $row['latitude'],
            'longitude' => $row['longitude'],
            'research' => $row['research'],
            'is_hidden' => false,
        ];
    }
}
