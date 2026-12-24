<?php

namespace App\Console\Commands;

use App\Support\Collections\Collections;
use App\Support\Collections\FileUpdate;
use Illuminate\Console\Command;

/**
 * Update existing records from a new version of a research file. A dry run unless `--apply` is given. A field an editor has changed is
 * reported and left alone; records the file has and the app does not are left to the import. Administrators only: it is run from the command line.
 */
class UpdateCollectionFromFile extends Command
{
    protected $signature = 'collections:update
        {collection : outdoors, galleries, find-help or lead-a-group}
        {--file= : Read another file (or, for lead-a-group, another folder) instead of the one in resources/data}
        {--apply : Write the changes. Without it nothing is written}';

    protected $description = 'Update existing records from a research file without overwriting what editors changed';

    private const SOURCES = [
        'outdoors' => [ImportOutings::class, 'source_id'],
        'galleries' => [ImportGalleries::class, 'source_id'],
        'find-help' => [ImportHelpResources::class, 'source_id'],
        'lead-a-group' => [ImportLeaderGuides::class, 'slug'],
    ];

    public function handle(): int
    {
        $collection = (string) $this->argument('collection');
        if (! Collections::has($collection)) {
            $this->error('Unknown collection. Use one of: '.implode(', ', Collections::keys()).'.');

            return self::FAILURE;
        }
        [$class, $key] = self::SOURCES[$collection];
        $importer = app($class);
        $rows = $importer->rowsFrom($this->option('file') ?: null);
        if ($rows === null) {
            $this->error('No records could be read from the file.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $report = FileUpdate::run($collection, $rows, $importer->recordFor(...), $key, $apply);

        foreach ($report['conflicts'] as $c) {
            $this->line("CONFLICT {$c['id']} {$c['field']}: the file says \"{$c['file']}\"; the record says \"{$c['ours']}\" (kept)");
        }
        foreach ($report['updated'] as $u) {
            $this->line("UPDATE {$u['id']}: ".implode(', ', $u['fields']));
        }
        $this->info(($apply ? 'Updated ' : 'Would update ').count($report['updated']).' records; '.count($report['conflicts']).' fields kept because an editor changed them; '
            .$report['same'].' unchanged; '.count($report['missing']).' in the file but not in the app (run the import for those).');
        if (! $apply) {
            $this->line('Nothing was written. Add --apply to write the changes.');
        }

        return self::SUCCESS;
    }
}
