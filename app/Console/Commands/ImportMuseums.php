<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Support\Collections\ImportedRecord;
use App\Support\Listings\ListingPictures;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the museums of resources/data/museums/museums.json (built by scripts/museum-corpus/build_seed.py in the project
 * folder from the intern's research) to the listings table. It only adds: a museum whose research id is already there
 * is left exactly as it is, so running it again does not undo an edit. It also adds the pictures listed in
 * resources/data/museums/pictures.json (files in resources/data/museums/pictures/, credits and licenses checked when they
 * were fetched). A picture is added once: the listing remembers the ids it was given (research.seeded_pictures), so one
 * that an editor removed or changed is not added again.
 */
class ImportMuseums extends Command
{
    protected $signature = 'museums:import
        {--dry-run : Say what would be added and write nothing}
        {--file= : Read another JSON file instead of resources/data/museums/museums.json}
        {--no-pictures : Add the museums without their pictures}
        {--confirm-no-ai : State that every picture in the pictures file is a photograph or image made without AI tools; pictures are added only with this}
        {--pictures-file= : Read another pictures JSON file; its picture files are in a "pictures" folder beside it}';

    protected $description = 'Add the museums that the app does not have yet';

    public function handle(ListingPictures $pictures): int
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
        // A new record starts In progress and not shown; the research file's own answer (shown) is kept in research_shown.
        $records = array_map(fn (array $row) => ImportedRecord::stamp($this->record($row), true), $new);

        if (! $dry) {
            DB::transaction(fn () => array_map(fn (array $record) => Listing::create($record), $records));
        }

        $flagged = count(array_filter($records, fn (array $r) => $r['needs_check']));
        $this->info(($dry ? 'Would add ' : 'Added ').count($records)." museums, all In progress and not shown ({$flagged} flagged as not confirmed). "
            .(count($rows) - count($records)).' were already there.');

        $added = $this->option('no-pictures') ? null : $this->pictures($pictures, $dry);
        if ($added !== null) {
            $this->info(($dry ? 'Would add ' : 'Added ')."{$added} pictures.");
        }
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
            'coordinate_source' => $row['latitude'] !== null ? 'research' : '',
            'research' => $row['research'],
        ];
    }

    /** Adds the pictures of pictures.json that a museum does not have. Null when there is no such file. */
    private function pictures(ListingPictures $pictures, bool $dry): ?int
    {
        $file = $this->option('pictures-file') ?: resource_path('data/museums/pictures.json');
        $folder = dirname($file).'/pictures/';
        $seed = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($seed)) {
            return null;
        }

        $added = 0;
        $listings = Listing::where('collection', Listing::MUSEUMS)->get()->keyBy('source_id');
        foreach ($seed as $sourceId => $entries) {
            $listing = $listings->get($sourceId);
            foreach ($entries as $entry) {
                $path = $folder.$entry['file'];
                if (! is_file($path)) {
                    $this->warn("Missing file {$entry['file']}; skipped.");

                    continue;
                }
                if ($listing === null) {
                    // A dry run counts the pictures of museums it has only just said it would add.
                    $dry ? $added++ : null;

                    continue;
                }
                if (in_array($entry['asset_id'], $listing->research['seeded_pictures'] ?? [], true) || $listing->pictures->contains('asset_id', $entry['asset_id'])) {
                    continue;
                }
                if ($dry) {
                    $added++;

                    continue;
                }
                if (! $this->option('confirm-no-ai')) {
                    $this->error('This file adds pictures. Run again with --confirm-no-ai to state that every picture in it is a photograph or image made without AI tools.');

                    return $added;
                }
                $details = [
                    'kind' => $entry['kind'], 'caption' => $entry['caption'], 'alt' => $entry['alt'], 'creator' => $entry['creator'],
                    'provider' => $entry['provider'], 'license' => $entry['license'], 'license_url' => $entry['license_url'],
                    'source_url' => $entry['source_url'], 'asset_id' => $entry['asset_id'], 'is_main' => $entry['is_main'],
                    'position' => $entry['position'], 'approved' => true,
                ] + PictureRights::forImport((string) $entry['license'], true, (string) $entry['creator'], (string) $entry['source_url']);
                if (($picture = $pictures->addFile($listing, $path, $entry['file'], $details)) !== null) {
                    $added++;
                    ImageDeclaration::record('listing_picture', $picture->id, null, 'import');
                    $research = $listing->research ?? [];
                    $research['seeded_pictures'] = [...($research['seeded_pictures'] ?? []), $entry['asset_id']];
                    $listing->update(['research' => $research]);
                }
            }
        }

        return $added;
    }
}
