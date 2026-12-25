<?php

namespace App\Console\Commands;

use App\Models\ArtPicture;
use App\Models\ListingPicture;
use App\Models\PlacePicture;
use App\Support\Pictures\PictureRights;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Clears and ticks the pictures already in place whose license is on the known open list and that name who made them and where they came
 * from (decision of 2026-12-24 15:32: no person needs to confirm an attribution that is already complete). It leaves alone a picture
 * anyone has acted on (cleared, withdrawn, refused, waiting), one with a permission-based license, and one with a missing creator or source.
 * The history of the record gets a line, with nobody named.
 */
class ClearListedPictures extends Command
{
    protected $signature = 'pictures:clear-listed
        {--dry-run : Say what would change and write nothing}';

    protected $description = 'Clear and tick the pictures whose open license, creator and source address are all on record';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $total = 0;

        foreach ([
            'Museums' => [ListingPicture::class, 'creator', 'source_url', fn (Model $p) => $p->listing],
            'Public Art' => [ArtPicture::class, 'credit', 'link', fn (Model $p) => $p->artwork],
            'Outdoors, Galleries and Markets' => [PlacePicture::class, 'creator', 'source_url', fn (Model $p) => $p->pictureable],
        ] as $label => [$model, $creator, $source, $parent]) {
            $done = 0;
            $model::query()->where('rights_status', 'not_checked')->whereNull('rights_checked_by')->orderBy('id')->each(function (Model $p) use ($creator, $source, $parent, $dry, &$done) {
                $known = PictureRights::qualifies((string) $p->license, (string) $p->{$creator}, (string) $p->{$source});
                if ($known === null || ($p->in_review ?? false)) {
                    return;
                }
                $done++;
                if ($dry) {
                    return;
                }
                $before = PictureRights::summary($p->rights_status, $p->rights_basis, $p->approved);
                $p->update([
                    'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => $known['basis'], 'rights_restriction' => $known['restriction'],
                    'rights_source' => 'import', 'rights_checked_on' => now('America/Los_Angeles')->toDateString(),
                ]);
                PictureRights::history($parent($p), $p->id, $before, PictureRights::summary($p->rights_status, $p->rights_basis, $p->approved).' (attribution complete)', null);
            });
            $this->line(sprintf('%s: %d picture%s %s.', $label, $done, $done === 1 ? '' : 's', $dry ? 'would be cleared and ticked' : 'cleared and ticked'));
            $total += $done;
        }
        $this->info($dry ? "Dry run: {$total} picture(s) would change, nothing written." : "{$total} picture(s) changed.");

        return self::SUCCESS;
    }
}
