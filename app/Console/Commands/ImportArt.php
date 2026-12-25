<?php

namespace App\Console\Commands;

use App\Models\Artist;
use App\Models\Artwork;
use App\Support\Collections\ImportedRecord;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads the art data files (resources/data/public-art) into the database. It only adds: a record whose code is already
 * there is left exactly as it is, so running it again does not undo anything edited in the dashboard.
 */
class ImportArt extends Command
{
    protected $signature = 'art:import
        {--apply : Write to the database; without it, only say what would be added}
        {--confirm-no-ai : State that every picture in the data files is a photograph or image made without AI tools; pictures are added only with this}';

    protected $description = 'Add the public art and artists in the data files that the database does not have yet';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $artists = $this->read('artists');
        $artworks = $this->read('artworks');

        $counts = DB::transaction(function () use ($apply, $artists, $artworks) {
            $newArtists = array_diff_key(array_column($artists, null, 'code'), Artist::pluck('id', 'code')->all());
            $newWorks = array_diff_key(array_column($artworks, null, 'code'), Artwork::pluck('id', 'code')->all());
            $pictures = array_sum(array_map(fn (array $work) => count($work['pictures']), $newWorks));

            if ($apply && $pictures > 0 && ! $this->option('confirm-no-ai')) {
                throw new \RuntimeException('These files add pictures. Run again with --confirm-no-ai to state that every picture in them is a photograph or image made without AI tools.');
            }
            if ($apply) {
                foreach ($newArtists as $artist) {
                    Artist::create([
                        'code' => $artist['code'],
                        'name' => $artist['name'],
                        'is_group' => $artist['group'],
                        'role' => $artist['role'],
                        'based_in' => $artist['basedIn'],
                        'website' => $artist['website'],
                        'is_memorial' => $artist['memorial'],
                    ]);
                }

                $artistIds = Artist::pluck('id', 'code');
                foreach ($newWorks as $work) {
                    $this->addWork($work, $artistIds->all());
                }
            }

            return [count($newArtists), count($newWorks), $pictures];
        });

        [$people, $works, $pictures] = $counts;
        $this->info(($apply ? 'Added' : 'Would add')." {$people} artists, {$works} artworks and {$pictures} pictures.");
        if (! $apply) {
            $this->line('Nothing was written. Run again with --apply.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $work
     * @param  array<string, int>  $artistIds
     */
    private function addWork(array $work, array $artistIds): void
    {
        // A new artwork starts In progress and not shown; it is not on the pages until an administrator makes it Public.
        $artwork = Artwork::create(ImportedRecord::stamp([
            'code' => $work['code'],
            'title' => $work['title'],
            'type' => $work['type'],
            'subtype' => $work['subtype'],
            'town' => $work['town'],
            'venue' => $work['venue'],
            'address' => $work['address'],
            'latitude' => $work['point'][0] ?? null,
            'longitude' => $work['point'][1] ?? null,
            'precision' => $work['precision'],
            'status' => $work['status'],
            'access' => $work['access'],
            'access_notes' => $work['accessNotes'],
            'setting' => $work['setting'],
            'year' => $work['year'],
            'materials' => $work['materials'],
            'dimensions' => $work['dimensions'],
            'description' => $work['description'],
            'themes' => $work['themes'],
            'credit' => $work['credit'],
            'program' => $work['program'],
            'commissioned_by' => $work['commissionedBy'],
            'hosted_by' => $work['hostedBy'],
            'funded_by' => $work['fundedBy'],
            'route66' => $work['route66'],
            'sources' => $work['sources'],
        ], true));

        foreach (array_values($work['artists']) as $position => $code) {
            if (isset($artistIds[$code])) {
                $artwork->artists()->attach($artistIds[$code], ['position' => $position]);
            }
        }

        foreach ($work['pictures'] as $position => $picture) {
            $created = $artwork->pictures()->create([
                'url' => $picture['url'],
                'link' => $picture['link'],
                'credit' => $picture['credit'],
                'license' => $picture['license'],
                'approved' => $picture['approved'] || PictureRights::qualifies((string) $picture['license'], (string) $picture['credit'], (string) $picture['link']) !== null,
                'position' => $position,
            ] + PictureRights::forImport((string) $picture['license'], (bool) $picture['approved'], (string) $picture['credit'], (string) $picture['link']));
            ImageDeclaration::record('art_picture', $created->id, null, 'import');
        }
    }

    /** @return list<array<string, mixed>> */
    private function read(string $name): array
    {
        return json_decode(file_get_contents(resource_path("data/public-art/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
