<?php

namespace App\Console\Commands;

use App\Models\Gallery;
use App\Support\Collections\ImportedRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the records of resources/data/galleries/galleries.json (built by scripts/gallery-corpus/build_seed.py in the
 * project folder from the intern's research) to the galleries table. It only adds: a record whose research id is
 * already there is left exactly as it is, so running it again does not undo an edit. Records outside the first public
 * set are added hidden, and a record on hold, historical, a group or a related brand is hidden and never shown.
 */
class ImportGalleries extends Command
{
    protected $signature = 'galleries:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read another JSON file instead of resources/data/galleries/galleries.json}';

    protected $description = 'Add the art gallery records that the app does not have yet';

    public function handle(): int
    {
        $file = $this->option('file') ?: resource_path('data/galleries/galleries.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($rows) || $rows === []) {
            $this->error("No records could be read from {$file}.");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $have = Gallery::pluck('id', 'source_id');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['source_id'])));

        if (! $dry) {
            DB::transaction(function () use ($new, $have) {
                foreach ($new as $row) {
                    $have[$row['source_id']] = Gallery::create($this->stamped($row))->id;
                }
                // Parents second: a child can come before its parent in the file.
                foreach ($new as $row) {
                    if ($row['parent'] && $have->has($row['parent'])) {
                        Gallery::whereKey($have[$row['source_id']])->update(['parent_id' => $have[$row['parent']]]);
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
        $file ??= resource_path('data/galleries/galleries.json');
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
            'city' => $row['city'],
            'area' => $row['area'],
            'kind' => $row['kind'] !== '' ? $row['kind'] : 'gallery',
            'state' => $row['state'],
            'venue_type' => $row['venue_type'],
            'location' => $row['location'],
            'hours_note' => $row['hours_note'],
            'visit' => $row['visit'],
            'focus' => $row['focus'],
            'phone' => $row['phone'],
            'email' => $row['email'],
            'show_contact' => $row['show_contact'],
            'sources' => $row['sources'],
            'checked_on' => $row['reviewed_on'] ?: null,
            'relationship' => $row['relationship'],
            'elsewhere_kind' => $row['elsewhere_kind'],
            'elsewhere_slug' => $row['elsewhere_slug'],
            'editorial_note' => $row['editorial_note'] !== '' ? $row['editorial_note'] : null,
            'verification_note' => $row['verification_note'] !== '' ? $row['verification_note'] : null,
            'needs_check' => true,
            // The record starts In progress and not shown; the file's answer is kept for the review.
            'research_shown' => (bool) $row['public'],
        ];
    }
}
