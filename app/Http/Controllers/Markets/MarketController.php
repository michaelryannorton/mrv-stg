<?php

namespace App\Http\Controllers\Markets;

use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\User;
use App\Services\Places\Geocoder;
use App\Support\Markets\MarketForm;
use App\Support\Markets\MarketSeasons;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Administrators and editors: the farmers market records behind /farmers-markets. Saving goes live at once. */
class MarketController extends Controller
{
    /** A record not confirmed for this long is listed as needing attention. */
    private const STALE_DAYS = 90;

    private const STATES = [
        'in' => 'In season',
        'out' => 'Out of season',
        'ended' => 'Season ended',
        'upcoming' => 'Season not started',
        'unknown' => 'No set dates',
    ];

    public function index(): Response
    {
        $today = MarketSeasons::today();
        $stale = CarbonImmutable::parse($today)->subDays(self::STALE_DAYS)->toDateString();

        $rows = Market::orderBy('city')->orderBy('name')->get()->map(function (Market $m) use ($today, $stale) {
            $state = MarketSeasons::state($m->seasons, $today);
            $checked = $m->checked_on?->toDateString();

            return [
                'id' => $m->id,
                'name' => $m->name,
                'city' => $m->city,
                'line' => $m->schedule_text !== '' ? $m->schedule_text : MarketSeasons::line($m->seasons),
                'season' => self::STATES[$state],
                'checked' => $checked ? CarbonImmutable::parse($checked)->format('M j, Y') : 'Never',
                'hidden' => $m->is_hidden,
                'attention' => $m->is_hidden ? [] : array_values(array_filter([
                    $state === 'ended' ? 'Season ended' : null,
                    $m->needs_check ? 'Flagged' : null,
                    $checked === null || $checked < $stale ? 'Not checked for '.self::STALE_DAYS.' days' : null,
                    $m->latitude === null ? 'No map point' : null,
                ])),
            ];
        });

        // Those needing attention first, hidden ones last; city and name order within each group.
        $rows = $rows->sortBy(fn (array $row) => $row['hidden'] ? 2 : ($row['attention'] === [] ? 1 : 0))->values();

        return Inertia::render('markets-admin/index', ['markets' => $rows]);
    }

    public function create(): Response
    {
        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values(null),
            'market' => null,
        ]);
    }

    public function edit(Market $market): Response
    {
        $editor = $market->updated_by ? User::find($market->updated_by)?->name : null;

        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values($market),
            'market' => [
                'id' => $market->id,
                'name' => $market->name,
                'builtLine' => MarketSeasons::line($market->seasons),
                'seasonNote' => MarketSeasons::note($market->seasons, $market->closed_dates ?? [], MarketSeasons::today()),
                'warnings' => MarketSeasons::warnings($market->seasons),
                'sources' => array_map(fn (array $s) => [
                    'name' => (string) ($s['name'] ?? ''),
                    'url' => (string) ($s['url'] ?? ''),
                ], $market->sources ?? []),
                'saved' => $editor ? "Last saved {$market->updated_at->timezone(MarketSeasons::TIMEZONE)->format('M j, Y')} by {$editor}." : null,
            ],
        ]);
    }

    public function store(Request $request, Geocoder $geocoder): RedirectResponse
    {
        $market = new Market(['slug' => '']);

        return $this->save($request, $market, $geocoder);
    }

    public function update(Request $request, Market $market, Geocoder $geocoder): RedirectResponse
    {
        return $this->save($request, $market, $geocoder);
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Market $market): RedirectResponse
    {
        $market->update(['checked_on' => MarketSeasons::today(), 'updated_by' => $request->user()->id]);

        return back()->with('success', "{$market->name}: marked as checked today.");
    }

    private function save(Request $request, Market $market, Geocoder $geocoder): RedirectResponse
    {
        $request->merge(MarketForm::withSchemes($request->only('website', 'links')));

        $validator = Validator::make($request->all(), MarketForm::rules(), MarketForm::messages());
        $validator->after(MarketForm::check(...));
        $data = $validator->validate();

        $new = ! $market->exists;
        $record = MarketForm::record($data, $new ? null : $market);
        [$latitude, $longitude] = $this->point($data, $record, $market);
        $problem = null;

        if ($latitude === null && $record['address'] !== '') {
            $address = stripos($record['address'], $record['city']) === false ? "{$record['address']}, {$record['city']}, CA" : $record['address'];
            try {
                $found = $geocoder->locate($address);
                if ($found === null) {
                    $problem = 'Saved, with no map point: the address was not found. Correct it, or type the latitude and longitude.';
                } else {
                    [$latitude, $longitude] = [$found['latitude'], $found['longitude']];
                }
            } catch (Throwable $e) {
                report($e);
                $problem = 'Saved, with no map point: the address lookup is not working. Type the latitude and longitude.';
            }
        }

        if ($new) {
            $record['slug'] = $this->slug($record['name'], $record['city']);
        }
        $market->fill([...$record, 'latitude' => $latitude, 'longitude' => $longitude, 'updated_by' => $request->user()->id])->save();

        $done = redirect()->route('markets.manage.edit', $market);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $market->is_hidden ? 'Saved. This market is hidden from the page.' : 'Saved. It is on the Farmers Markets page now.');
    }

    /**
     * The typed point, or none when the address changed and the old point was left in place.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $record
     * @return array{0: ?float, 1: ?float}
     */
    private function point(array $data, array $record, Market $market): array
    {
        $latitude = isset($data['latitude']) ? round((float) $data['latitude'], 8) : null;
        $longitude = isset($data['longitude']) ? round((float) $data['longitude'], 8) : null;

        $moved = $market->exists && $record['address'] !== $market->address;
        $same = $latitude === ($market->latitude === null ? null : round($market->latitude, 8))
            && $longitude === ($market->longitude === null ? null : round($market->longitude, 8));

        return $moved && $same ? [null, null] : [$latitude, $longitude];
    }

    private function slug(string $name, string $city): string
    {
        $base = Str::limit(Str::slug("{$name} {$city}"), 100, '') ?: 'market';
        $slug = $base;
        for ($n = 2; Market::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
