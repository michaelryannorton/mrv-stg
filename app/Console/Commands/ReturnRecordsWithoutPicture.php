<?php

namespace App\Console\Commands;

use App\Support\Collections\Collections;
use App\Support\Collections\PictureWatch;
use App\Support\Collections\Review;
use Illuminate\Console\Command;

/**
 * Returns every Public record that has no picture ticked for the page, Cleared and not expired to an editor, in Museums, Public Art,
 * Outdoors, Art Galleries and Farmers Markets (decision of 2026-12-24 15:32). The history of each record gets a line with the reason.
 * Run `pictures:clear-listed` first, so a picture whose attribution is complete counts.
 */
class ReturnRecordsWithoutPicture extends Command
{
    protected $signature = 'records:return-without-picture
        {--dry-run : Say which records would be returned and write nothing}';

    protected $description = 'Take every Public record with no approved picture off the page and return it to an editor';

    private const KEYS = ['museums', 'public-art', 'outdoors', 'galleries', 'markets'];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $batch = Review::batch();
        $total = 0;

        foreach (self::KEYS as $key) {
            $collection = Collections::get($key);
            $count = 0;
            $names = [];
            $collection->query()->where('review_state', 'public')->orderBy('id')->each(function ($record) use ($dry, $batch, $collection, &$count, &$names) {
                if (! PictureWatch::failing($record)) {
                    return;
                }
                $count++;
                if (count($names) < 5) {
                    $names[] = (string) $record->{$collection->recordName};
                }
                PictureWatch::settle($record, null, $batch, ! $dry);
            });
            $this->line(sprintf('%s: %d record%s %s%s', $collection->label, $count, $count === 1 ? '' : 's', $dry ? 'would be returned' : 'returned', $names === [] ? '.' : ' (for example: '.implode('; ', $names).')'));
            $total += $count;
        }
        $this->info($dry ? "Dry run: {$total} record(s) would be returned, nothing written." : "{$total} record(s) returned.".' Batch '.$batch);

        return self::SUCCESS;
    }
}
