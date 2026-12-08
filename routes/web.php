<?php

use App\Http\Controllers\Admin\ChannelController;
use App\Http\Controllers\Admin\ClipController;
use App\Http\Controllers\Admin\EventEditController;
use App\Http\Controllers\Admin\EventModerationController;
use App\Http\Controllers\Admin\PlaceController;
use App\Http\Controllers\Admin\SourceSettingsController;
use App\Http\Controllers\Admin\SubmissionModerationController;
use App\Http\Controllers\Admin\UserAssignmentController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Arts\ArtistController;
use App\Http\Controllers\Arts\ArtworkController;
use App\Http\Controllers\Arts\MyArtistPageController;
use App\Http\Controllers\Arts\PictureController;
use App\Http\Controllers\Arts\ReviewController;
use App\Http\Controllers\Arts\ShowController;
use App\Http\Controllers\ChannelPageController;
use App\Http\Controllers\Content\FooterController;
use App\Http\Controllers\Content\MediaController;
use App\Http\Controllers\Content\MenuController;
use App\Http\Controllers\Content\PageController as ContentPageController;
use App\Http\Controllers\Content\SiteSettingsController;
use App\Http\Controllers\CurateController;
use App\Http\Controllers\CuratorProfileController;
use App\Http\Controllers\Data\QueryController;
use App\Http\Controllers\Data\SummaryController;
use App\Http\Controllers\EventCalendarController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\Holiday\ReviewController as HolidayReviewController;
use App\Http\Controllers\Holiday\SignupController as HolidaySignupController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\Markets\MarketController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicSubmissionController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveMadePage;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// The public pages ported from the production weather site (port phases 3 to 6). Each loads its own data in the browser.
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('route-66', [PublicPageController::class, 'route66Index'])->name('route66.index');
Route::get('route-66/{site}', [PublicPageController::class, 'route66Show'])->where('site', '[A-Za-z0-9._~-]{1,64}')->name('route66.show');
Route::get('farmers-markets', [PublicPageController::class, 'markets'])->name('markets.index');
Route::get('holiday-lights', [PublicPageController::class, 'holidayLights'])->name('holiday.index');
Route::get('holiday-lights/add', [HolidaySignupController::class, 'create'])->name('holiday.create');
Route::post('holiday-lights/add', [HolidaySignupController::class, 'store'])->middleware('throttle:holiday-signups')->name('holiday.store');
Route::get('data-explorer', [PublicPageController::class, 'dataExplorer'])->name('data.index');
Route::get('city-explorer', [PublicPageController::class, 'city'])->name('city.index');
Route::get('overview', [PublicPageController::class, 'overview'])->name('overview.index');
Route::get('earthquakes', [PublicPageController::class, 'earthquakes'])->name('earthquakes.index');
Route::get('groundwater', [PublicPageController::class, 'groundwater'])->name('groundwater.index');
Route::get('air-quality', [PublicPageController::class, 'airQuality'])->name('airquality.index');
Route::get('garden-and-grow', [PublicPageController::class, 'garden'])->name('garden.index');
Route::get('climate-projections', [PublicPageController::class, 'climate'])->name('climate.index');
Route::get('public-art', [PublicPageController::class, 'publicArt'])->name('art.index');
Route::get('public-art/{artwork}', [PublicPageController::class, 'artwork'])->where('artwork', '[A-Z0-9-]{1,16}')->name('art.show');
Route::get('local-artists', [PublicPageController::class, 'artists'])->name('artists.index');
Route::get('local-artists/{artist}', [PublicPageController::class, 'artist'])->where('artist', '[A-Z0-9-]{1,16}')->name('artists.show');

// Recreation (not on the production weather site). Their words are in resources/js/content/recreation.ts.
Route::get('manual', ManualController::class)->name('manual.index');
Route::get('activities', [PublicPageController::class, 'activities'])->name('activities.index');
Route::get('activities/geocaching', [PublicPageController::class, 'geocaching'])->name('activities.geocaching');

// The weather data the ported pages read (port phase 7): the legacy API's request shapes, served by this app from the weather
// database, read only. Behind the invite-only gate like every page (on staging only a signed-in visitor gets data; public at launch).
// No Inertia and no preload headers on data: Inertia sets `Vary: X-Inertia`, which would replace the `Vary: Accept-Encoding` the compressed answers need.
Route::prefix('data/v1')->middleware('throttle:weather-data')->withoutMiddleware([HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class])->group(function () {
    Route::get('query.php', QueryController::class)->name('data.query');
    Route::get('climate_summary.php', [SummaryController::class, 'climate'])->name('data.climate');
    Route::get('groundwater_summary.php', [SummaryController::class, 'groundwater'])->name('data.groundwater');
    Route::get('snow_summary.php', [SummaryController::class, 'snow'])->name('data.snow');
});

// Local environment only: the port's component sheet (port/phase-1), compared with production's look. Never
// registered on staging, on production or under test.
if (app()->environment('local')) {
    Route::get('port/components', function (Request $request) {
        $season = $request->query('season');

        return Inertia::render('port/components', [
            // Production's markup, with its one renamed class (`container` is `mrv-container` here, see mrv.css).
            'html' => preg_replace_callback(
                '/class="([^"]*)"/',
                fn (array $m) => 'class="'.preg_replace('/(?<![\w-])container(?![\w-])/', 'mrv-container', $m[1]).'"',
                file_get_contents(base_path('../port/phase-1/reference/sheet-body.html')),
            ),
            'season' => in_array($season, ['winter', 'spring', 'summer', 'fall'], true) ? $season : null,
        ]);
    })->name('port.components');

    // The map and chart wrappers (port phase 2), compared with production's own map.js and CDN libraries.
    Route::get('port/maps-charts', fn () => Inertia::render('port/maps-charts', [
        'inputs' => json_decode(file_get_contents(base_path('../port/phase-2/reference/inputs.json')), true),
    ]))->name('port.maps-charts');
}

Route::get('events', [EventController::class, 'index'])->name('events.index');
// "Add to calendar": one published event as an .ics file.
Route::get('events/{uuid}/calendar.ics', EventCalendarController::class)->whereUuid('uuid')->name('events.calendar');

// Public channel pages (Phase 2 slice 1d-ii). Only active channels are public; an administrator
// can preview the others at the same address.
Route::get('channels', [ChannelPageController::class, 'index'])->name('channels.index');
Route::get('channels/{channel:slug}', [ChannelPageController::class, 'show'])->name('channels.show');

// Open to anonymous visitors, so both routes are rate limited (AppServiceProvider::configurePublicSubmissionLimits).
Route::get('submit-event', [PublicSubmissionController::class, 'create'])->middleware('throttle:submission-lookups')->name('submit.create');
Route::post('submit-event', [PublicSubmissionController::class, 'store'])->middleware('throttle:submissions')->name('submit.store');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    // The curator workspace (Phase 2 slice 1c-ii). Needs the channels.curate permission; every
    // action is then authorized per channel by ChannelPolicy, which answers 404 for channels the
    // user is not assigned to.
    Route::middleware('permission:channels.curate')->prefix('curate')->name('curate.')->group(function () {
        Route::get('/', [CurateController::class, 'index'])->name('index');
        Route::get('channels/{channel:slug}', [CurateController::class, 'show'])->name('channels.show');
        Route::post('channels/{channel:slug}/events/{event}/{action}', [CurateController::class, 'act'])
            ->whereNumber('event')
            ->where('action', 'feature|unfeature|exclude|restore|add')
            ->name('channels.act');
    });

    // The signed-in user's own public profile (Phase 2 slice 1c-iii). No id in the URL.
    Route::middleware('permission:profile.edit')->group(function () {
        Route::get('curate/profile', [CuratorProfileController::class, 'edit'])->name('curate.profile.edit');
        Route::put('curate/profile', [CuratorProfileController::class, 'update'])->name('curate.profile.update');
    });

    // Page content: administrators and editors. Kept outside /admin, which stays administrator-only.
    Route::prefix('content')->name('content.')->middleware('role:administrator|editor')->group(function () {
        Route::get('pages', [ContentPageController::class, 'index'])->name('pages.index');
        Route::post('pages', [ContentPageController::class, 'store'])->name('pages.store');
        Route::put('pages/{key}/address', [ContentPageController::class, 'rename'])->name('pages.address');
        Route::get('pages/{key}/edit', [ContentPageController::class, 'edit'])->name('pages.edit');
        Route::get('pages/{key}/preview', [ContentPageController::class, 'preview'])->name('pages.preview');
        Route::put('pages/{key}', [ContentPageController::class, 'save'])->name('pages.save');
        Route::post('pages/{key}/publish', [ContentPageController::class, 'publish'])->name('pages.publish');
        Route::post('pages/{key}/cancel-schedule', [ContentPageController::class, 'cancelSchedule'])->name('pages.unschedule');
        Route::post('pages/{key}/built-in', [ContentPageController::class, 'builtIn'])->name('pages.built-in');
        Route::post('pages/{key}/restore', [ContentPageController::class, 'restore'])->name('pages.restore');
        Route::post('text', [ContentPageController::class, 'text'])->name('text');

        Route::get('menu', [MenuController::class, 'edit'])->name('menu.edit');
        Route::put('menu', [MenuController::class, 'save'])->name('menu.save');
        Route::delete('menu', [MenuController::class, 'reset'])->name('menu.reset');

        Route::get('footer', [FooterController::class, 'edit'])->name('footer.edit');
        Route::put('footer', [FooterController::class, 'save'])->name('footer.save');
        Route::delete('footer', [FooterController::class, 'reset'])->name('footer.reset');

        Route::get('settings', [SiteSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SiteSettingsController::class, 'save'])->name('settings.save');
        Route::delete('settings', [SiteSettingsController::class, 'reset'])->name('settings.reset');

        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::get('media/list', [MediaController::class, 'list'])->name('media.list');
        Route::post('media', [MediaController::class, 'store'])->name('media.store');
        Route::put('media/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
    });

    // Farmers markets: administrators and editors.
    Route::prefix('manage/markets')->name('markets.manage.')->middleware('role:administrator|editor')->group(function () {
        Route::get('/', [MarketController::class, 'index'])->name('index');
        Route::get('create', [MarketController::class, 'create'])->name('create');
        Route::post('/', [MarketController::class, 'store'])->name('store');
        Route::get('{market}', [MarketController::class, 'edit'])->whereNumber('market')->name('edit');
        Route::put('{market}', [MarketController::class, 'update'])->whereNumber('market')->name('update');
        Route::post('{market}/checked', [MarketController::class, 'checked'])->whereNumber('market')->name('checked');
    });

    // Holiday Lights signups: administrators and editors. Kept outside /admin, which stays administrator-only.
    Route::prefix('manage/holiday')->name('holiday.manage.')->middleware('role:administrator|editor')->group(function () {
        Route::get('/', [HolidayReviewController::class, 'index'])->name('index');
        Route::get('{submission}', [HolidayReviewController::class, 'edit'])->whereNumber('submission')->name('edit');
        Route::put('{submission}', [HolidayReviewController::class, 'update'])->whereNumber('submission')->name('update');
        Route::post('{submission}/publish', [HolidayReviewController::class, 'publish'])->whereNumber('submission')->name('publish');
        Route::post('{submission}/close', [HolidayReviewController::class, 'close'])->whereNumber('submission')->name('close');
        Route::delete('{submission}', [HolidayReviewController::class, 'destroy'])->whereNumber('submission')->name('destroy');
    });

    // The art section's dashboard: administrators and editors. Kept outside /admin, which stays administrator-only.
    Route::prefix('manage/arts')->name('arts.')->middleware('permission:art.manage')->group(function () {
        Route::get('artworks', [ArtworkController::class, 'index'])->name('artworks.index');
        Route::get('artworks/create', [ArtworkController::class, 'create'])->name('artworks.create');
        Route::post('artworks', [ArtworkController::class, 'store'])->name('artworks.store');
        Route::get('artworks/{artwork}/edit', [ArtworkController::class, 'edit'])->whereNumber('artwork')->name('artworks.edit');
        Route::put('artworks/{artwork}', [ArtworkController::class, 'update'])->whereNumber('artwork')->name('artworks.update');

        Route::get('artists', [ArtistController::class, 'index'])->name('artists.index');
        Route::get('artists/create', [ArtistController::class, 'create'])->name('artists.create');
        Route::post('artists', [ArtistController::class, 'store'])->name('artists.store');
        Route::get('artists/{artist}/edit', [ArtistController::class, 'edit'])->whereNumber('artist')->name('artists.edit');
        Route::put('artists/{artist}', [ArtistController::class, 'update'])->whereNumber('artist')->name('artists.update');

        Route::post('pictures', [PictureController::class, 'store'])->name('pictures.store');
        Route::put('pictures/{picture}', [PictureController::class, 'update'])->whereNumber('picture')->name('pictures.update');
        Route::delete('pictures/{picture}', [PictureController::class, 'destroy'])->whereNumber('picture')->name('pictures.destroy');
        Route::post('pictures/{picture}/main', [PictureController::class, 'main'])->whereNumber('picture')->name('pictures.main');

        Route::get('shows', [ShowController::class, 'index'])->name('shows.index');
        Route::get('shows/create', [ShowController::class, 'create'])->name('shows.create');
        Route::post('shows', [ShowController::class, 'store'])->name('shows.store');
        Route::get('shows/{show}/edit', [ShowController::class, 'edit'])->whereNumber('show')->name('shows.edit');
        Route::put('shows/{show}', [ShowController::class, 'update'])->whereNumber('show')->name('shows.update');
        Route::delete('shows/{show}', [ShowController::class, 'destroy'])->whereNumber('show')->name('shows.destroy');
        Route::post('shows/{show}/approve', [ReviewController::class, 'approveShow'])->whereNumber('show')->name('shows.approve');
        Route::post('shows/{show}/decline', [ReviewController::class, 'declineShow'])->whereNumber('show')->name('shows.decline');

        Route::get('changes', [ReviewController::class, 'changes'])->name('changes.index');
        Route::post('changes/{change}/approve', [ReviewController::class, 'approve'])->whereNumber('change')->name('changes.approve');
        Route::post('changes/{change}/decline', [ReviewController::class, 'decline'])->whereNumber('change')->name('changes.decline');
        Route::get('permissions', [ReviewController::class, 'permissions'])->name('permissions');
    });

    // An artist's own page. No id in the address: it is the artist record tied to the signed-in account.
    Route::prefix('my-artist-page')->name('artist-page.')->middleware('permission:artist-page.edit')->group(function () {
        Route::get('/', [MyArtistPageController::class, 'edit'])->name('edit');
        Route::put('/', [MyArtistPageController::class, 'update'])->name('update');
        Route::post('pictures', [MyArtistPageController::class, 'addPicture'])->middleware('throttle:30,60')->name('pictures.store');
        Route::delete('pictures/{picture}', [MyArtistPageController::class, 'removePicture'])->whereNumber('picture')->name('pictures.destroy');
        Route::post('shows', [MyArtistPageController::class, 'addShow'])->middleware('throttle:30,60')->name('shows.store');
        Route::put('shows/{show}', [MyArtistPageController::class, 'updateShow'])->whereNumber('show')->middleware('throttle:30,60')->name('shows.update');
        Route::delete('shows/{show}', [MyArtistPageController::class, 'removeShow'])->whereNumber('show')->name('shows.destroy');
    });

    // Every /admin route is administrator-only. Curators and editors get their own /curate pages
    // (Phase 2 slice 1c) and never reach these; see community/Community Phase 2 Slice 1 Plan.md.
    Route::prefix('admin')->name('admin.')->middleware('role:administrator')->group(function () {
        Route::get('events', [EventModerationController::class, 'index'])->name('events.index');
        Route::post('events/bulk', [EventModerationController::class, 'bulk'])->name('events.bulk');
        Route::post('events/details', [EventModerationController::class, 'details'])->name('events.details');
        Route::get('events/{event}/edit', [EventEditController::class, 'edit'])->name('events.edit');
        Route::put('events/{event}', [EventEditController::class, 'update'])->name('events.update');
        Route::post('events/{event}/sync-field', [EventEditController::class, 'syncField'])->name('events.sync-field');

        Route::get('clip', [ClipController::class, 'create'])->name('clip.create');
        Route::post('clip', [ClipController::class, 'store'])->name('clip.store');
        Route::get('drafts', [ClipController::class, 'drafts'])->name('drafts.index');
        Route::post('drafts/{event}/publish', [ClipController::class, 'publishDraft'])->name('drafts.publish');

        Route::get('places', [PlaceController::class, 'index'])->name('places.index');
        Route::put('places/{venue}', [PlaceController::class, 'update'])->name('places.update');

        Route::get('sources', [SourceSettingsController::class, 'index'])->name('sources.index');
        Route::put('sources/{source}', [SourceSettingsController::class, 'update'])->name('sources.update');

        Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::get('channels/create', [ChannelController::class, 'create'])->name('channels.create');
        Route::post('channels', [ChannelController::class, 'store'])->name('channels.store');
        Route::get('channels/{channel}/edit', [ChannelController::class, 'edit'])->name('channels.edit');
        Route::put('channels/{channel}', [ChannelController::class, 'update'])->name('channels.update');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/resend', [UserController::class, 'resend'])->name('users.resend');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/remove', [UserController::class, 'remove'])->name('users.remove');
        Route::post('users/{user}/assignments', [UserAssignmentController::class, 'store'])->name('users.assignments.store');
        Route::put('users/{user}/assignments/{channel}', [UserAssignmentController::class, 'update'])->name('users.assignments.update');
        Route::delete('users/{user}/assignments/{channel}', [UserAssignmentController::class, 'destroy'])->name('users.assignments.destroy');

        Route::get('submissions', [SubmissionModerationController::class, 'index'])->name('submissions.index');
        Route::post('submissions/bulk', [SubmissionModerationController::class, 'bulk'])->name('submissions.bulk');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Last: answers an address no other route does. It serves a page made in the editor, or is a 404, so an unknown address
// (and /register, which has no route) stays a 404. ResolveMadePage decides this before a session is started.
Route::fallback([PublicPageController::class, 'made'])->middleware(ResolveMadePage::class);
