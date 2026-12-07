<?php

namespace App\Console\Commands;

use App\Models\Artist;
use App\Models\Artwork;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Replaces research wording in art records already imported (resources/data/public-art/wording.json: what the text was,
 * and what a visitor should read). A field is changed only while it still holds the old text, so anything edited in the
 * dashboard is left alone.
 */
class RewordArt extends Command
{
    protected $signature = 'art:reword {--apply : Write to the database; without it, only say what would change}';

    protected $description = 'Replace research wording in imported art records that nobody has edited';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $entries = json_decode(file_get_contents(resource_path('data/public-art/wording.json')), true, flags: JSON_THROW_ON_ERROR);

        [$changed, $done, $kept] = DB::transaction(function () use ($apply, $entries) {
            $records = [
                'artwork' => Artwork::all()->keyBy('code'),
                'artist' => Artist::all()->keyBy('code'),
            ];
            $changed = 0;
            $done = 0;
            $kept = [];

            foreach ($entries as ['kind' => $kind, 'code' => $code, 'field' => $field, 'was' => $was, 'now' => $now]) {
                $record = $records[$kind][$code] ?? null;
                if ($record === null) {
                    continue;
                }

                $current = (string) $record->{$field};
                if ($current === $now) {
                    $done++;
                } elseif ($current !== $was) {
                    $kept[] = "{$code} {$field}";
                } else {
                    $changed++;
                    if ($apply) {
                        $record->update([$field => $now]);
                    }
                }
            }

            return [$changed, $done, $kept];
        });

        $this->info(($apply ? 'Changed' : 'Would change')." {$changed} fields; {$done} already reworded; ".count($kept).' edited since the import and left alone.');
        foreach ($kept as $line) {
            $this->line("  left alone: {$line}");
        }
        if (! $apply) {
            $this->line('Nothing was written. Run again with --apply.');
        }

        return self::SUCCESS;
    }
}
