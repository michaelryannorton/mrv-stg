<?php

namespace App\Console\Commands;

use App\Models\Gallery;
use App\Models\Outing;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Fills in visitor wording (the summary) from a file of drafts in resources/data/wording/, for outdoor places or galleries.
 * The file is a JSON object of record number to wording. It changes nothing unless --apply is given, and it only fills a
 * record whose wording is empty: wording an editor has written or changed is never overwritten. Wording goes live as soon
 * as it is saved, so an editor reads the drafts first (the file is the thing to review).
 */
class ApplyWording extends Command
{
    private const MAX = 500;

    protected $signature = 'wording:apply
        {collection : outings or galleries}
        {--file= : The drafts file (default resources/data/wording/<collection>-1.json)}
        {--apply : Write the wording; without it only say what would change}';

    protected $description = 'Fill in empty visitor wording from a reviewed file of drafts';

    /** @var array<string, class-string<Model>> */
    private const MODELS = ['outings' => Outing::class, 'galleries' => Gallery::class];

    public function handle(): int
    {
        $collection = (string) $this->argument('collection');
        if (! isset(self::MODELS[$collection])) {
            $this->error('The collection is outings or galleries.');

            return self::FAILURE;
        }
        $file = $this->option('file') ?: resource_path("data/wording/{$collection}-1.json");
        $drafts = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($drafts) || $drafts === []) {
            $this->error("No drafts could be read from {$file}.");

            return self::FAILURE;
        }
        foreach ($drafts as $id => $text) {
            if (! is_string($id) || ! is_string($text) || trim($text) === '' || mb_strlen($text) > self::MAX) {
                $this->error("The wording for {$id} is empty, not text, or over ".self::MAX.' characters. Nothing was written.');

                return self::FAILURE;
            }
        }

        $model = self::MODELS[$collection];
        $records = $model::whereIn('source_id', array_keys($drafts))->get()->keyBy('source_id');
        $set = $had = 0;
        foreach ($drafts as $id => $text) {
            $record = $records->get($id);
            if ($record === null) {
                continue;
            }
            if (trim((string) $record->summary) !== '') {
                $had++;

                continue;
            }
            $set++;
            if ($this->option('apply')) {
                $record->update(['summary' => trim($text)]);
            }
        }

        $missing = count($drafts) - $records->count();
        $this->info(($this->option('apply') ? 'Wrote wording for ' : 'Would write wording for ').$set.' records. '.$had.' already had wording and were left alone. '.$missing.' were not found.');
        if (! $this->option('apply')) {
            $this->line('Nothing was written. Add --apply to write it.');
        }

        return self::SUCCESS;
    }
}
