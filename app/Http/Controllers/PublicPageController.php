<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveMadePage;
use App\Models\HelpReport;
use App\Models\Listing;
use App\Models\Page;
use App\Services\Content\PageVersions;
use App\Support\ArtDirectory;
use App\Support\Content\EditablePages;
use App\Support\FindHelp\HelpCategories;
use App\Support\FindHelp\HelpDirectory;
use App\Support\Galleries\GalleryDirectory;
use App\Support\HolidayForm;
use App\Support\HolidayLights;
use App\Support\Leaders\LeaderGuides;
use App\Support\Listings\ListingDirectory;
use App\Support\Markets\MarketDirectory;
use App\Support\Outdoors\OutingDirectory;
use App\Support\SubmissionFormGuard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public pages ported from the production weather site (docs: logs/2026 1014 1618 Scoping Full Port Of
 * Production Into Laravel.md). They load their data in the browser: Route 66 from the static files in
 * public/route66/data, the others from the weather API (resources/js/lib/mrv/api.ts). The Local Arts pages are the
 * exception: they are sent their data. Nothing here reads the database.
 */
class PublicPageController extends Controller
{
    public function home(Request $request, PageVersions $versions): Response
    {
        return $this->edited($request, $versions, 'home') ?? $this->page($request, 'home');
    }

    public function route66Index(Request $request): Response
    {
        return $this->page($request, 'route66/index');
    }

    public function route66Show(Request $request, string $site): Response
    {
        return $this->page($request, 'route66/show', ['siteId' => $site]);
    }

    /** Farmers markets, from the app's database (MarketDirectory). */
    public function markets(Request $request, MarketDirectory $markets): Response
    {
        return $this->page($request, 'markets/index', ['markets' => $markets->cards()]);
    }

    /** Museums, from the app's database (ListingDirectory). */
    public function museums(Request $request, ListingDirectory $listings): Response
    {
        return $this->page($request, 'museums/index', ['museums' => $listings->cards(Listing::MUSEUMS)]);
    }

    public function museum(Request $request, ListingDirectory $listings, string $slug): Response
    {
        $museum = $listings->detail(Listing::MUSEUMS, $slug);
        abort_if($museum === null, 404);

        return $this->page($request, 'museums/show', ['museum' => $museum]);
    }

    /** Outdoor recreation, from the app's database (OutingDirectory). */
    public function outdoors(Request $request, OutingDirectory $outings): Response
    {
        return $this->page($request, 'outdoors/index', ['outings' => $outings->cards()]);
    }

    public function outing(Request $request, OutingDirectory $outings, string $slug): Response
    {
        $outing = $outings->detail($slug);
        abort_if($outing === null, 404);

        return $this->page($request, 'outdoors/show', ['outing' => $outing]);
    }

    public function findHelp(Request $request, HelpDirectory $help): Response
    {
        return $this->page($request, 'find-help/index', [
            'resources' => $help->cards(),
            'needs' => HelpCategories::tree(),
            'places' => HelpDirectory::PLACES,
            'private' => $help->isPrivate(),
        ]);
    }

    public function helpResource(Request $request, HelpDirectory $help, string $slug): Response
    {
        $resource = $help->detail($slug);
        abort_if($resource === null, 404);

        return $this->page($request, 'find-help/show', ['resource' => $resource, 'private' => $help->isPrivate(), 'formToken' => SubmissionFormGuard::issue(), 'reportKinds' => HelpReport::KINDS]);
    }

    public function leadAGroup(Request $request, LeaderGuides $guides): Response
    {
        return $this->page($request, 'lead-a-group/index', ['stages' => $guides->index(), 'private' => $guides->isPrivate()]);
    }

    public function leaderGuide(Request $request, LeaderGuides $guides, string $slug): Response
    {
        $guide = $guides->detail($slug);
        abort_if($guide === null, 404);

        return $this->page($request, 'lead-a-group/show', ['guide' => $guide, 'private' => $guides->isPrivate()]);
    }

    public function galleries(Request $request, GalleryDirectory $galleries): Response
    {
        return $this->page($request, 'galleries/index', ['galleries' => $galleries->cards()]);
    }

    public function gallery(Request $request, GalleryDirectory $galleries, string $slug): Response
    {
        $gallery = $galleries->detail($slug);
        abort_if($gallery === null, 404);

        return $this->page($request, 'galleries/show', ['gallery' => $gallery]);
    }

    public function dataExplorer(Request $request): Response
    {
        return $this->page($request, 'data/index');
    }

    public function overview(Request $request): Response
    {
        return $this->page($request, 'overview/index');
    }

    public function earthquakes(Request $request): Response
    {
        return $this->page($request, 'earthquakes/index');
    }

    public function groundwater(Request $request): Response
    {
        return $this->page($request, 'groundwater/index');
    }

    public function airQuality(Request $request): Response
    {
        return $this->page($request, 'airquality/index');
    }

    public function city(Request $request): Response
    {
        return $this->page($request, 'city/index');
    }

    /** Two to four communities side by side (resources/js/lib/mrv/compare.ts). Not on the old production site. */
    public function compare(Request $request): Response
    {
        return $this->page($request, 'compare/index');
    }

    public function garden(Request $request): Response
    {
        return $this->page($request, 'garden/index');
    }

    public function climate(Request $request): Response
    {
        return $this->page($request, 'climate/index');
    }

    /** The Holiday Light Tour: the organizers' map (holiday:sync) and the signups published on this site. */
    public function holidayLights(Request $request, HolidayLights $lights): Response
    {
        return $this->page($request, 'holiday-lights/index', [
            'places' => $lights->places(),
            'fetchedAt' => $lights->snapshot()['fetchedAt'],
            'mapUrl' => HolidayLights::mapUrl(),
            'signupsOpen' => HolidayForm::signupsOpen(),
            'season' => HolidayForm::season(),
        ]);
    }

    /** Local Arts: public art and its artists, from resources/data/public-art (ArtDirectory). */
    public function publicArt(Request $request, ArtDirectory $art): Response
    {
        return $this->page($request, 'art/index', ['artworks' => $art->artworkCards()]);
    }

    public function artwork(Request $request, ArtDirectory $art, string $artwork): Response
    {
        return $this->page($request, 'art/show', $art->artwork($artwork) ?? abort(404));
    }

    public function artists(Request $request, ArtDirectory $art): Response
    {
        return $this->page($request, 'artists/index', ['artists' => $art->artistCards()]);
    }

    public function artist(Request $request, ArtDirectory $art, string $artist): Response
    {
        return $this->page($request, 'artists/show', $art->artist($artist) ?? abort(404));
    }

    /** Recreation: pages written for this app, not ported. */
    public function activities(Request $request, PageVersions $versions): Response
    {
        return $this->edited($request, $versions, 'activities') ?? $this->page($request, 'activities/index');
    }

    public function geocaching(Request $request, PageVersions $versions): Response
    {
        return $this->edited($request, $versions, 'geocaching') ?? $this->page($request, 'activities/geocaching');
    }

    /** The version published in the editor, if there is one. Until then the page built into the code is shown. */
    private function edited(Request $request, PageVersions $versions, string $key): ?Response
    {
        $definition = EditablePages::find($key);
        $page = Page::where('path', $definition['path'])->first();
        $live = $page ? $versions->live($page) : null;

        return $live ? $this->page($request, 'content/show', [
            'page' => $live->prepared,
            'title' => $live->title,
            'description' => $live->description,
            'nav' => $definition['nav'],
        ]) : null;
    }

    /** A page made in the editor, at the address its maker chose. ResolveMadePage has found its live version. */
    public function made(Request $request): Response
    {
        $live = $request->attributes->get(ResolveMadePage::ATTRIBUTE);
        abort_unless($live, 404);

        return $this->page($request, 'content/show', [
            'page' => $live->prepared,
            'title' => $live->title,
            'description' => $live->description,
            'nav' => 'page-'.$live->page_id,
        ]);
    }

    /**
     * `?preview=1` shows production's navigation with every page linked and no account link, so the page can be
     * compared with production's (port/phase-3/tools/compare_pages.mjs). Honoured only in the local environment.
     *
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, string $component, array $props = []): Response
    {
        if (app()->environment('local') && $request->boolean('preview')) {
            $props['preview'] = true;
        }

        return Inertia::render($component, $props);
    }
}
