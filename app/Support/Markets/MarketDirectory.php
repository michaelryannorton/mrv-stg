<?php

namespace App\Support\Markets;

use App\Models\Market;
use App\Support\ExternalUrl;
use App\Support\Pictures\PlacePicturePresenter;
use Carbon\CarbonImmutable;

/**
 * The one way market records reach the public page: a fixed list of fields. Internal notes, research sources, the
 * imported record and account details are never part of it. The field names are the old data endpoint's, so the card,
 * map and legend read them unchanged (resources/js/lib/mrv/markets.ts).
 */
class MarketDirectory
{
    public const PROGRAMS = [
        'ebt' => 'CalFresh / SNAP EBT',
        'market_match' => 'Market Match',
        'senior_wic' => 'Senior WIC',
    ];

    /** @return list<array<string, mixed>> */
    public function cards(?string $today = null): array
    {
        $today ??= MarketSeasons::today();

        return PlacePicturePresenter::listed(Market::with('pictures.media')->where('is_hidden', false))->orderBy('city')->orderBy('name')->get()
            ->map(fn (Market $m) => $this->card($m, $today))->all();
    }

    /** @return array<string, mixed> */
    private function card(Market $m, string $today): array
    {
        $programs = [];
        foreach (self::PROGRAMS as $key => $label) {
            $answer = $m->programs[$key] ?? 'no';
            if ($answer !== 'no') {
                $programs[] = ['program' => $label, 'status' => $answer === 'yes' ? 'accepted' : 'unconfirmed'];
            }
        }

        $links = [];
        foreach ($m->links ?? [] as $link) {
            if ($url = ExternalUrl::web($link['url'] ?? null)) {
                $links[] = ['platform' => $link['platform'], 'url' => $url];
            }
        }

        return [
            'id' => $m->id,
            'name' => $m->name,
            'city' => $m->city,
            'region' => $m->region,
            'latitude' => $m->latitude,
            'longitude' => $m->longitude,
            'schedule_summary' => $m->schedule_text !== '' ? $m->schedule_text : MarketSeasons::line($m->seasons),
            'venue_name' => $m->venue_name ?: null,
            'address' => $m->address ?: null,
            'description_short' => $m->description ?: null,
            'official_url' => ExternalUrl::web($m->website),
            'verification_status' => $m->needs_check ? 'check' : 'verified',
            // The card writes its own full stop after the reason.
            'status_note' => rtrim($m->check_note, '. ') ?: null,
            'product_categories' => $m->products ?? [],
            'assistance_programs' => $programs,
            'social_accounts' => $links,
            'season_note' => MarketSeasons::note($m->seasons, $m->closed_dates ?? [], $today),
            'checked_label' => $m->checked_on ? 'Details last checked '.CarbonImmutable::parse($m->checked_on)->format('F Y') : null,
            'picture' => PlacePicturePresenter::card($m),
        ];
    }
}
