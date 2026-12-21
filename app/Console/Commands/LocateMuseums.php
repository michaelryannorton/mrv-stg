<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Services\Places\CensusGeocoder;
use App\Services\Places\Geocoder;
use App\Services\Places\GeocodioGeocoder;
use App\Support\Listings\ListingDirectory;
use Illuminate\Console\Command;
use Throwable;

/**
 * Gives the museums a visitor can walk into, and that have no map point, one looked up from the street address. Only
 * the street address and town are sent to the service. A point a museum already has is never replaced. A dry run (the
 * default) lists the addresses and sends nothing.
 */
class LocateMuseums extends Command
{
    protected $signature = 'museums:locate
        {--apply : Look the addresses up and save the points; without it nothing is sent}
        {--with= : census or geocodio instead of the configured service (the Census service refuses the production server)}';

    protected $description = 'Look up map points for museums that have a street address and no point';

    public function handle(): int
    {
        $todo = Listing::where('collection', Listing::MUSEUMS)->whereNull('latitude')->where('street_address', '!=', '')
            ->whereIn('visit_mode', ListingDirectory::MAP_MODES)->orderBy('id')->get();

        if (! $this->option('apply')) {
            $this->info($todo->count().' museums have a street address and no map point:');
            foreach ($todo as $l) {
                $this->line("  {$l->name}: {$l->street_address}, {$l->community}, CA");
            }
            $this->line('Nothing was sent. Add --apply to look them up.');

            return self::SUCCESS;
        }

        $geocoder = match ($this->option('with')) {
            'census' => app(CensusGeocoder::class),
            'geocodio' => app(GeocodioGeocoder::class),
            default => app(Geocoder::class),
        };

        [$found, $missed] = [0, 0];
        foreach ($todo as $i => $l) {
            $address = self::variants($l->street_address, $l->community)[0];
            try {
                $answer = null;
                foreach (self::variants($l->street_address, $l->community) as $n => $try) {
                    if ($i > 0 || $n > 0) {
                        sleep(1);
                    }
                    if ($answer = $geocoder->locate($try)) {
                        break;
                    }
                }
            } catch (Throwable $e) {
                $this->error("Stopped at {$l->name}: {$e->getMessage()}");

                return self::FAILURE;
            }
            if ($answer === null) {
                $missed++;
                $this->warn("Not found: {$l->name} ({$address})");

                continue;
            }
            $l->update(['latitude' => $answer['latitude'], 'longitude' => $answer['longitude'], 'coordinate_source' => $geocoder->name()]);
            $found++;
        }
        $this->info("Saved {$found} points with {$geocoder->name()}; {$missed} addresses were not found.");

        return self::SUCCESS;
    }

    /** Postal towns for places the services know under another name. */
    private const POSTAL_TOWN = ['Calico' => 'Yermo'];

    /**
     * The address as stored, then a plainer form: the unit, suite or floor left off, and the common words shortened (the
     * Census service finds "557 W Lancaster Blvd" where it misses "557 West Lancaster Boulevard").
     *
     * @return list<string>
     */
    public static function variants(string $street, string $town): array
    {
        // The town is added unless the address already names it after a comma ("Lancaster" is also a street here).
        $first = preg_match('/,\s*'.preg_quote($town, '/').'\b/i', $street) ? $street : "{$street}, {$town}, CA";
        $plain = preg_replace('/,\s*(suite|ste\.?|unit|cottage|building|bldg\.?|room|rm\.?|floor|\w+ floor|#)\b[^,]*/i', '', $street);
        $plain = preg_replace(['/\bWest\b/i', '/\bEast\b/i', '/\bNorth\b/i', '/\bSouth\b/i'], ['W', 'E', 'N', 'S'], $plain);
        $plain = preg_replace(['/\bBoulevard\b/i', '/\bAvenue\b/i', '/\bStreet\b/i', '/\bRoad\b/i', '/\bDrive\b/i', '/\bLane\b/i'], ['Blvd', 'Ave', 'St', 'Rd', 'Dr', 'Ln'], $plain);
        $postal = self::POSTAL_TOWN[$town] ?? $town;
        $second = "{$plain}, {$postal}, CA";

        return array_values(array_unique([$first, $second]));
    }
}
