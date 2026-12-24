<?php

namespace App\Console\Commands;

use App\Models\HelpResource;
use App\Support\Collections\ImportedRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the records of resources/data/help/resources.json (built by scripts/support-corpus/build_seed.py in the project
 * folder from the intern's research) to the help_resources table. It only adds: a record whose research id is already
 * there is left exactly as it is, so running it again does not undo an edit. Every record comes in as the research left
 * it: pending (listed, not confirmed), or hold or closed and hidden. None comes in as ready.
 */
class ImportHelpResources extends Command
{
    protected $signature = 'help:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read another JSON file instead of resources/data/help/resources.json}';

    protected $description = 'Add the Find Help records that the app does not have yet';

    public function handle(): int
    {
        $file = $this->option('file') ?: resource_path('data/help/resources.json');
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($rows) || $rows === []) {
            $this->error("No records could be read from {$file}.");

            return self::FAILURE;
        }

        $have = HelpResource::pluck('id', 'source_id');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['source_id'])));

        if (! $this->option('dry-run')) {
            DB::transaction(function () use ($new) {
                foreach ($new as $row) {
                    HelpResource::create($this->stamped($row));
                }
            });
        }

        $hidden = count(array_filter($new, fn (array $row) => $row['hidden']));
        $this->info(($this->option('dry-run') ? 'Would add ' : 'Added ').count($new).' records, all In progress and not shown ('.(count($new) - $hidden)." listed in the research file, {$hidden} on hold or closed). "
            .(count($rows) - count($new)).' were already there.');
        if ($this->option('dry-run')) {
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
        $file ??= resource_path('data/help/resources.json');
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
            'source_id' => $row['source_id'], 'slug' => $row['slug'], 'name' => $row['name'], 'scope' => $row['scope'], 'type' => $row['type'],
            'description' => $row['description'], 'intake' => $row['intake'] !== '' ? $row['intake'] : null,
            'phone' => $row['phone'], 'email' => $row['email'], 'show_email' => $row['show_email'],
            'address' => $row['address'], 'show_address' => $row['show_address'],
            'cta_url' => $row['cta_url'], 'cta_directory' => $row['cta_directory'],
            'categories' => $row['categories'], 'areas' => $row['areas'], 'audience' => $row['audience'],
            'hours' => $row['hours'], 'eligibility' => $row['eligibility'] !== '' ? $row['eligibility'] : null, 'cost' => $row['cost'], 'languages' => $row['languages'],
            'organization' => $row['organization'], 'sources' => $row['sources'], 'evidence' => $row['evidence'],
            // A record never comes in as ready: only an editor's confirmation makes it so.
            'status' => in_array($row['status'], ['pending', 'hold', 'closed'], true) ? $row['status'] : 'hold',
            'urgent' => $row['urgent'], 'priority' => $row['priority'], 'queue_rank' => $row['queue_rank'],
            'checked_on' => $row['reviewed_on'] ?: null, 'related' => $row['related'],
            'editorial_note' => $row['editorial_note'] !== '' ? $row['editorial_note'] : null,
            'research_shown' => ! $row['hidden'],
        ];
    }
}
