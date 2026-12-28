<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\ChannelController;
use App\Http\Controllers\Admin\ClipController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\EmailWordingController;
use App\Http\Controllers\Admin\EventEditController;
use App\Http\Controllers\Admin\EventModerationController;
use App\Http\Controllers\Admin\GroupApplicationsController as AdminGroupApplicationsController;
use App\Http\Controllers\Admin\GroupController as AdminGroupController;
use App\Http\Controllers\Admin\PictureRightsController;
use App\Http\Controllers\Admin\PlaceController;
use App\Http\Controllers\Admin\RemovedPhotoController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\Safety\HistoryController as SafetyHistoryController;
use App\Http\Controllers\Admin\Safety\QueueController as SafetyQueueController;
use App\Http\Controllers\Admin\Safety\SettingsController as SafetySettingsController;
use App\Http\Controllers\Admin\SourceSettingsController;
use App\Http\Controllers\Admin\SubmissionModerationController;
use App\Http\Controllers\Admin\UserAssignmentController;
use App\Http\Controllers\Admin\UserCollectionAccessController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserMarketController;
use App\Http\Controllers\Admin\UserOrganizationController;
use App\Http\Controllers\Admin\UserPermissionController;
use App\Http\Controllers\Admin\UserSafetyPowersController;
use App\Http\Controllers\Arts\ArtistController;
use App\Http\Controllers\Arts\ArtworkController;
use App\Http\Controllers\Arts\MyArtistPageController;
use App\Http\Controllers\Arts\PictureController;
use App\Http\Controllers\Arts\ReviewController;
use App\Http\Controllers\Arts\ShowController;
use App\Http\Controllers\ChannelPageController;
use App\Http\Controllers\Collections\CollectionExportController;
use App\Http\Controllers\Collections\PlacePictureController;
use App\Http\Controllers\Content\FooterController;
use App\Http\Controllers\Content\MediaController;
use App\Http\Controllers\Content\MenuController;
use App\Http\Controllers\Content\PageController as ContentPageController;
use App\Http\Controllers\Content\SiteSettingsController;
use App\Http\Controllers\CurateController;
use App\Http\Controllers\CuratorProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Data\GardenController;
use App\Http\Controllers\Data\QueryController;
use App\Http\Controllers\Data\SummaryController;
use App\Http\Controllers\Data\TownNowController;
use App\Http\Controllers\Data\ValleyController;
use App\Http\Controllers\DetailsController;
use App\Http\Controllers\EventCalendarController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FindHelp\HelpReportAdminController;
use App\Http\Controllers\FindHelp\HelpReportController;
use App\Http\Controllers\FindHelp\HelpResourceController;
use App\Http\Controllers\Galleries\GalleryController;
use App\Http\Controllers\Groups\AppealController;
use App\Http\Controllers\Groups\ApplicationsController;
use App\Http\Controllers\Groups\ApplyController;
use App\Http\Controllers\Groups\AttendanceNoteController;
use App\Http\Controllers\Groups\CalendarController;
use App\Http\Controllers\Groups\EventAttendanceController;
use App\Http\Controllers\Groups\EventEmailController;
use App\Http\Controllers\Groups\EventFeedbackController;
use App\Http\Controllers\Groups\EventGuestController;
use App\Http\Controllers\Groups\EventHostController;
use App\Http\Controllers\Groups\EventInviteController;
use App\Http\Controllers\Groups\EventPictureController;
use App\Http\Controllers\Groups\EventPrintController;
use App\Http\Controllers\Groups\EventResponseController;
use App\Http\Controllers\Groups\EventTemplateController;
use App\Http\Controllers\Groups\FileController;
use App\Http\Controllers\Groups\GroupActivityController;
use App\Http\Controllers\Groups\GroupClosingController;
use App\Http\Controllers\Groups\GroupConcernController;
use App\Http\Controllers\Groups\GroupController;
use App\Http\Controllers\Groups\GroupEventController;
use App\Http\Controllers\Groups\GroupExportController;
use App\Http\Controllers\Groups\GroupHelpController;
use App\Http\Controllers\Groups\GroupInvitationController;
use App\Http\Controllers\Groups\GroupMemberController;
use App\Http\Controllers\Groups\GroupMessageController;
use App\Http\Controllers\Groups\GroupProfileController;
use App\Http\Controllers\Groups\GroupQuestionController;
use App\Http\Controllers\Groups\GroupSafetyController;
use App\Http\Controllers\Groups\GroupSettingsController;
use App\Http\Controllers\Groups\GroupsHomeController;
use App\Http\Controllers\Groups\GroupSitemapController;
use App\Http\Controllers\Groups\GroupTermsController;
use App\Http\Controllers\Groups\GuideController;
use App\Http\Controllers\Groups\JoinController;
use App\Http\Controllers\Groups\ModerationController;
use App\Http\Controllers\Groups\OpenJoinController;
use App\Http\Controllers\Groups\PhotoController;
use App\Http\Controllers\Groups\PublicEventController;
use App\Http\Controllers\Groups\PublicHostController;
use App\Http\Controllers\Groups\SavedEventController;
use App\Http\Controllers\Groups\TopicController;
use App\Http\Controllers\Groups\TopicScheduleController;
use App\Http\Controllers\Holiday\ReviewController as HolidayReviewController;
use App\Http\Controllers\Holiday\SignupController as HolidaySignupController;
use App\Http\Controllers\Leaders\LeaderGuideController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\Markets\MarketController;
use App\Http\Controllers\Markets\MarketManagerController;
use App\Http\Controllers\Museums\MuseumController;
use App\Http\Controllers\Museums\PictureController as MuseumPictureController;
use App\Http\Controllers\Organizations\ManagerEventController;
use App\Http\Controllers\Outdoors\OutingController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicSubmissionController;
use App\Http\Middleware\EnsureHolidayLightsOn;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireGroupTerms;
use App\Http\Middleware\ResolveMadePage;
use App\Support\Collections\Collections;
use App\Support\Groups\Photos;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

// The public pages ported from the production weather site (port phases 3 to 6). Each loads its own data in the browser.
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('route-66', [PublicPageController::class, 'route66Index'])->name('route66.index');
Route::get('route-66/{site}', [PublicPageController::class, 'route66Show'])->where('site', '[A-Za-z0-9._~-]{1,64}')->name('route66.show');
Route::get('farmers-markets', [PublicPageController::class, 'markets'])->name('markets.index');
Route::get('museums', [PublicPageController::class, 'museums'])->name('museums.index');
Route::get('museums/{slug}', [PublicPageController::class, 'museum'])->where('slug', '[a-z0-9-]{1,120}')->name('museums.show');
Route::get('galleries', [PublicPageController::class, 'galleries'])->name('galleries.index');
Route::get('galleries/{slug}', [PublicPageController::class, 'gallery'])->where('slug', '[a-z0-9-]{1,120}')->name('galleries.show');
Route::get('find-help', [PublicPageController::class, 'findHelp'])->name('findhelp.index');
Route::get('find-help/{slug}', [PublicPageController::class, 'helpResource'])->where('slug', '[a-z0-9-]{1,120}')->name('findhelp.show');
Route::post('find-help/{slug}/report', [HelpReportController::class, 'store'])->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:help-report')->name('findhelp.report');
Route::get('lead-a-group', [PublicPageController::class, 'leadAGroup'])->name('lead.index');
Route::get('lead-a-group/{slug}', [PublicPageController::class, 'leaderGuide'])->where('slug', '[a-z0-9-]{1,120}')->name('lead.show');
Route::get('outdoors', [PublicPageController::class, 'outdoors'])->name('outdoors.index');
Route::get('outdoors/{slug}', [PublicPageController::class, 'outing'])->where('slug', '[a-z0-9-]{1,120}')->name('outdoors.show');
// Hidden while `services.holiday_lights.enabled` is false (404).
Route::middleware(EnsureHolidayLightsOn::class)->group(function () {
    Route::get('holiday-lights', [PublicPageController::class, 'holidayLights'])->name('holiday.index');
    Route::get('holiday-lights/add', [HolidaySignupController::class, 'create'])->name('holiday.create');
    Route::post('holiday-lights/add', [HolidaySignupController::class, 'store'])->middleware('throttle:holiday-signups')->name('holiday.store');
});

// Holiday Lights signups: administrators and editors. Outside the signed-in group so that, while the section is hidden, a visitor who is
// not signed in gets the same 404 as for any unknown address (the check comes before the sign-in redirect). Kept outside /admin, which stays administrator-only.
Route::prefix('manage/holiday')->name('holiday.manage.')->middleware([EnsureHolidayLightsOn::class, 'auth', 'role:administrator|editor'])->group(function () {
    Route::get('/', [HolidayReviewController::class, 'index'])->name('index');
    Route::get('{submission}', [HolidayReviewController::class, 'edit'])->whereNumber('submission')->name('edit');
    Route::put('{submission}', [HolidayReviewController::class, 'update'])->whereNumber('submission')->name('update');
    Route::post('{submission}/publish', [HolidayReviewController::class, 'publish'])->whereNumber('submission')->name('publish');
    Route::post('{submission}/close', [HolidayReviewController::class, 'close'])->whereNumber('submission')->name('close');
    Route::delete('{submission}', [HolidayReviewController::class, 'destroy'])->whereNumber('submission')->name('destroy');
});
Route::get('data-explorer', [PublicPageController::class, 'dataExplorer'])->name('data.index');
Route::get('weather-by-town', [PublicPageController::class, 'city'])->name('city.index');
// The page's name until 2026-12-28. Links keep their town.
Route::get('city-explorer', fn (Request $request) => redirect()->route('city.index', $request->only('city'), 301));
Route::get('compare-cities', [PublicPageController::class, 'compare'])->name('compare.index');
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
    Route::get('now/{city}', TownNowController::class)->whereNumber('city')->name('data.now');
    Route::get('valley', [ValleyController::class, 'summary'])->name('data.valley');
    Route::get('valley/week', [ValleyController::class, 'week'])->name('data.valley.week');
    Route::get('garden/{city}', GardenController::class)->whereNumber('city')->name('data.garden');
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

// Joining a group, with or without an account. Open while the site is private: the invitation is what lets a person in.
Route::prefix('join')->name('groups.join.')->group(function () {
    Route::get('/', [JoinController::class, 'code'])->name('code');
    Route::middleware('throttle:group-join')->group(function () {
        Route::post('/', [JoinController::class, 'lookup'])->name('lookup');
        Route::get('policy/terms', [JoinController::class, 'terms'])->name('terms');
        Route::get('policy/privacy', [JoinController::class, 'privacy'])->name('privacy');
        Route::get('confirm/{token}', [JoinController::class, 'confirm'])->name('confirm');
        Route::post('confirm/{token}', [JoinController::class, 'confirmStore'])->name('confirm.store');
        Route::get('{code}', [JoinController::class, 'show'])->name('show');
        Route::post('{code}', [JoinController::class, 'store'])->middleware('throttle:group-signup')->name('store');
    });
});

// What a calendar app subscribes to. It cannot sign in, so the link is signed instead, and keeps no session.
Route::get('calendar/{user}/events.ics', [CalendarController::class, 'feed'])->name('groups.calendar.feed')
    ->whereNumber('user')->middleware(['signed:relative', 'throttle:group-calendar'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class]);

// The link in a "confirm your details" email: signed, and it signs the person in and opens the screen where they
// check the details. It marks nothing; the Confirm current button on that screen does.
Route::get('details/{kind}/{subject}/{user}', [DetailsController::class, 'open'])->whereIn('kind', ['market'])->whereNumber(['subject', 'user'])
    ->middleware(['signed:relative', 'throttle:30,1'])->name('details.open');

// The choice of email from a group, from the signed link in a message. Open without signing in.
Route::prefix('email/events/{membership}')->name('groups.unsubscribe.')->whereNumber('membership')->middleware(['signed:relative', 'throttle:group-email-link'])->group(function () {
    Route::get('/', [EventEmailController::class, 'show'])->name('show');
    Route::post('/', [EventEmailController::class, 'save'])->name('update');
});

// The same for a person who answered an event of a group they are not in: all email from groups, on or off.
Route::prefix('email/answers/{user}')->name('groups.unsubscribe.answers.')->whereNumber('user')->middleware(['signed:relative', 'throttle:group-email-link'])->group(function () {
    Route::get('/', [EventEmailController::class, 'showAccount'])->name('show');
    Route::post('/', [EventEmailController::class, 'saveAccount'])->name('update');
});

// A photo picked for a group's public page. The controller decides who is sent it.
Route::get('groups/{group}/public-photos/{photo}/{size}', [PhotoController::class, 'publicImage'])
    ->whereUuid('photo')->whereIn('size', Photos::SIZES)->middleware('throttle:120,1')->name('groups.public-photo');

// Reporting a public group or event page, signed in or not.
Route::get('groups/{group:slug}/concern', [GroupConcernController::class, 'create'])->name('groups.concern.create');
Route::post('groups/{group:slug}/concern', [GroupConcernController::class, 'store'])->middleware('throttle:group-concern')->name('groups.concern.store');

Route::middleware(['auth'])->group(function () {
    // Groups. Every route here is named groups.*, which is what an account that came in through a group can reach.
    // Before the group's own address, which would otherwise take these words for a group.
    Route::get('groups/accept', [GroupTermsController::class, 'show'])->name('groups.accept');
    Route::post('groups/accept', [GroupTermsController::class, 'store'])->name('groups.accept.store');
    Route::get('groups/help', GroupHelpController::class)->name('groups.help');
    // A person with an account joining a Public group that lets people join on their own. Before the terms are asked for: the page asks for them.
    Route::get('groups/{group:slug}/join', [OpenJoinController::class, 'show'])->name('groups.open-join.show');
    Route::post('groups/{group:slug}/join', [OpenJoinController::class, 'store'])->middleware('throttle:group-open-join')->name('groups.open-join.store');
    Route::get('groups/{group:slug}/apply', [ApplyController::class, 'show'])->name('groups.apply.show');
    Route::post('groups/{group:slug}/apply', [ApplyController::class, 'store'])->middleware('throttle:group-apply')->name('groups.apply.store');
    Route::put('groups/{group:slug}/apply', [ApplyController::class, 'update'])->middleware('throttle:group-apply')->name('groups.apply.update');
    Route::delete('groups/{group:slug}/apply', [ApplyController::class, 'destroy'])->middleware('throttle:group-apply')->name('groups.apply.destroy');
    Route::get('groups/{group:slug}/applications', [ApplicationsController::class, 'index'])->name('groups.applications.index');
    Route::post('groups/{group:slug}/applications/approve', [ApplicationsController::class, 'approve'])->name('groups.applications.approve');
    Route::post('groups/{group:slug}/applications/decline', [ApplicationsController::class, 'decline'])->name('groups.applications.decline');

    // Everything else asks for the current terms first.
    Route::middleware(RequireGroupTerms::class)->group(function () {
        // Before the group's own address, which would otherwise take "blocked" for a group.
        Route::get('groups/blocked', [GroupSafetyController::class, 'blocked'])->name('groups.blocked.index');
        Route::delete('groups/blocked/{block}', [GroupSafetyController::class, 'unblock'])->whereNumber('block')->name('groups.blocked.destroy');
        Route::post('groups/blocked/hidden/{report}/show', [GroupSafetyController::class, 'showAgain'])->whereNumber('report')->name('groups.hidden.show');
        Route::get('groups/attendance', [EventAttendanceController::class, 'history'])->name('groups.attendance');
        Route::get('groups/saved', [SavedEventController::class, 'index'])->name('groups.saved');
        Route::get('groups/calendar', [CalendarController::class, 'index'])->name('groups.calendar.index');
        Route::post('groups/calendar', [CalendarController::class, 'store'])->name('groups.calendar.store');
        Route::delete('groups/calendar', [CalendarController::class, 'destroy'])->name('groups.calendar.destroy');
        Route::get('groups/decisions', [AppealController::class, 'decisions'])->name('groups.decisions.index');
        Route::post('groups/decisions/{decision}', [AppealController::class, 'store'])->whereNumber('decision')->middleware('throttle:group-report')->name('groups.decisions.appeal');
        Route::get('groups/appeals', [AppealController::class, 'index'])->name('groups.appeals.index');
        Route::put('groups/appeals/{appeal}', [AppealController::class, 'update'])->whereNumber('appeal')->name('groups.appeals.update');
        Route::get('groups/{group:slug}/settings', [GroupSettingsController::class, 'edit'])->name('groups.settings.edit');
        Route::put('groups/{group:slug}/settings', [GroupSettingsController::class, 'update'])->name('groups.settings.update');
        Route::post('groups/{group:slug}/closing', [GroupClosingController::class, 'store'])->name('groups.closing.store');
        Route::delete('groups/{group:slug}/closing', [GroupClosingController::class, 'destroy'])->name('groups.closing.destroy');
        Route::put('groups/{group:slug}/members/{membership}/title', [GroupMemberController::class, 'title'])->whereNumber('membership')->name('groups.members.title');
        Route::prefix('groups/{group:slug}')->name('groups.')->group(function () {
            Route::get('members', [GroupMemberController::class, 'index'])->name('members.index');
            Route::get('members/export', [GroupExportController::class, 'members'])->name('members.export');
            Route::post('leave', [GroupMemberController::class, 'leave'])->name('leave');
            Route::put('email', [EventEmailController::class, 'update'])->name('email.update');
            Route::post('ownership', [GroupMemberController::class, 'respondToOffer'])->name('ownership.respond');
            Route::put('naming', [GroupMemberController::class, 'naming'])->name('naming');
            Route::get('profile', [GroupProfileController::class, 'edit'])->name('profile.edit');
            Route::put('profile', [GroupProfileController::class, 'update'])->name('profile.update');
            Route::post('questions', [GroupQuestionController::class, 'store'])->middleware('throttle:group-report')->name('questions.store');
            Route::get('questions', [GroupQuestionController::class, 'index'])->name('questions.index');
            Route::put('questions/{question}', [GroupQuestionController::class, 'update'])->whereNumber('question')->name('questions.update');
            Route::post('questions/{question}/block', [GroupQuestionController::class, 'block'])->whereNumber('question')->name('questions.block');
            Route::post('questions/{question}/report', [GroupQuestionController::class, 'report'])->whereNumber('question')
                ->middleware('throttle:group-report')->name('questions.report');
            Route::delete('ownership', [GroupMemberController::class, 'withdrawOffer'])->name('ownership.withdraw');
            Route::post('report', [GroupSafetyController::class, 'reportGroup'])->middleware('throttle:group-report')->name('report');
            Route::get('reports', [GroupSafetyController::class, 'reports'])->name('reports.index');
            Route::put('reports/{report}', [GroupSafetyController::class, 'updateReport'])->whereNumber('report')->name('reports.update');

            Route::prefix('moderation')->name('moderation.')->group(function () {
                Route::get('/', [ModerationController::class, 'index'])->name('index');
                Route::put('rules', [ModerationController::class, 'updateRules'])->name('rules');
                Route::put('pause', [ModerationController::class, 'pauseGroup'])->name('pause');
                Route::post('members/{membership}', [ModerationController::class, 'pauseMember'])->whereNumber('membership')->name('members.pause');
                Route::delete('members/{membership}', [ModerationController::class, 'resumeMember'])->whereNumber('membership')->name('members.resume');
                Route::put('topics/{topic}', [ModerationController::class, 'topic'])->whereUuid('topic')->name('topics');
                Route::put('replies/{reply}', [ModerationController::class, 'reply'])->whereNumber('reply')->name('replies');
                Route::put('photos/{photo}', [ModerationController::class, 'photo'])->whereUuid('photo')->name('photos');
                Route::put('site-holds/{hold}', [ModerationController::class, 'siteHold'])->whereNumber('hold')->name('site-holds');
            });

            Route::prefix('photos')->name('photos.')->group(function () {
                Route::get('/', [PhotoController::class, 'index'])->name('index');
                Route::post('/', [PhotoController::class, 'store'])->middleware('throttle:30,1')->name('store');
                Route::get('{photo}/{size}', [PhotoController::class, 'image'])->whereUuid('photo')->whereIn('size', Photos::SIZES)->name('image');
                Route::delete('{photo}', [PhotoController::class, 'destroy'])->whereUuid('photo')->name('destroy');
                Route::post('{photo}/public', [PhotoController::class, 'showPublicly'])->whereUuid('photo')->name('public');
                Route::delete('{photo}/public', [PhotoController::class, 'takeOffPublicPage'])->whereUuid('photo')->name('public.destroy');
                Route::post('{photo}/report', [GroupSafetyController::class, 'reportPhoto'])->whereUuid('photo')
                    ->middleware('throttle:group-report')->name('report');
            });

            Route::prefix('files')->name('files.')->group(function () {
                Route::get('/', [FileController::class, 'index'])->name('index');
                Route::post('/', [FileController::class, 'store'])->name('store');
                Route::get('{file}', [FileController::class, 'download'])->whereUuid('file')->name('download');
                Route::delete('{file}', [FileController::class, 'destroy'])->whereUuid('file')->name('destroy');
            });

            Route::prefix('guides')->name('guides.')->group(function () {
                Route::get('/', [GuideController::class, 'index'])->name('index');
                Route::get('new', [GuideController::class, 'create'])->name('create');
                Route::post('/', [GuideController::class, 'store'])->name('store');
                Route::get('{guide}', [GuideController::class, 'show'])->whereUuid('guide')->name('show');
                Route::get('{guide}/edit', [GuideController::class, 'edit'])->whereUuid('guide')->name('edit');
                Route::put('{guide}', [GuideController::class, 'update'])->whereUuid('guide')->name('update');
                Route::delete('{guide}', [GuideController::class, 'destroy'])->whereUuid('guide')->name('destroy');
            });

            Route::prefix('topics')->name('topics.')->group(function () {
                Route::get('/', [TopicController::class, 'index'])->name('index');
                Route::get('scheduled', [TopicScheduleController::class, 'index'])->name('scheduled.index');
                Route::post('scheduled', [TopicScheduleController::class, 'store'])->name('scheduled.store');
                Route::delete('scheduled/{schedule}', [TopicScheduleController::class, 'destroy'])->whereNumber('schedule')->name('scheduled.destroy');
                Route::post('/', [TopicController::class, 'store'])->name('store');
                Route::prefix('{topic}')->whereUuid('topic')->group(function () {
                    Route::get('/', [TopicController::class, 'show'])->name('show');
                    Route::put('/', [TopicController::class, 'update'])->name('update');
                    Route::delete('/', [TopicController::class, 'destroy'])->name('destroy');
                    Route::post('report', [GroupSafetyController::class, 'reportTopic'])->middleware('throttle:group-report')->name('report');
                    Route::put('poll', [TopicController::class, 'poll'])->name('poll');
                    Route::put('vote', [TopicController::class, 'vote'])->middleware('throttle:group-react')->name('vote');
                    Route::put('reaction', [TopicController::class, 'react'])->middleware('throttle:group-react')->name('react');
                    Route::put('replies/{reply}/reaction', [TopicController::class, 'reactReply'])->whereNumber('reply')
                        ->middleware('throttle:group-react')->name('replies.react');
                    Route::post('replies', [TopicController::class, 'reply'])->name('replies.store');
                    Route::delete('replies/{reply}', [TopicController::class, 'destroyReply'])->whereNumber('reply')->name('replies.destroy');
                    Route::post('replies/{reply}/report', [GroupSafetyController::class, 'reportReply'])->whereNumber('reply')
                        ->middleware('throttle:group-report')->name('replies.report');
                });
            });

            Route::get('activity', [GroupActivityController::class, 'index'])->name('activity');
            Route::get('announce', [GroupMessageController::class, 'create'])->name('messages.create');
            Route::post('announce', [GroupMessageController::class, 'store'])->name('messages.store');
            Route::delete('messages/{message}', [GroupMessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
            Route::put('messages/{message}/pin', [GroupMessageController::class, 'pin'])->whereNumber('message')->name('messages.pin');
            Route::post('messages/{message}/resume', [GroupMessageController::class, 'resume'])->whereNumber('message')->name('messages.resume');
            Route::post('messages/{message}/report', [GroupSafetyController::class, 'reportMessage'])->whereNumber('message')->middleware('throttle:group-report')->name('messages.report');

            Route::get('events/new', [GroupEventController::class, 'create'])->name('events.create');
            Route::post('events', [GroupEventController::class, 'store'])->name('events.store');
            Route::prefix('events/{uuid}')->name('events.')->whereUuid('uuid')->group(function () {
                Route::get('edit', [GroupEventController::class, 'edit'])->name('edit');
                Route::put('/', [GroupEventController::class, 'update'])->name('update');
                Route::delete('/', [GroupEventController::class, 'destroy'])->name('destroy');
                Route::post('hosts', [EventHostController::class, 'store'])->name('hosts.store');
                Route::post('hosts/respond', [EventHostController::class, 'respond'])->name('hosts.respond');
                Route::delete('hosts/{host}', [EventHostController::class, 'destroy'])->whereNumber('host')->name('hosts.destroy');
                Route::get('check-in', [EventAttendanceController::class, 'show'])->name('check-in.show');
                Route::post('check-in', [EventAttendanceController::class, 'store'])->name('check-in.store');
                Route::post('check-in/all', [EventAttendanceController::class, 'all'])->name('check-in.all');
                Route::post('attendance-note', [AttendanceNoteController::class, 'store'])->middleware('throttle:group-report')->name('attendance-note');
                Route::post('attendance-note/later', [AttendanceNoteController::class, 'later'])->name('attendance-note.later');
                Route::post('waiver-reminder', [GroupEventController::class, 'remindWaiver'])->middleware('throttle:group-report')->name('waiver-reminder');
                Route::post('check-in/code', [EventAttendanceController::class, 'newCode'])->name('check-in.code');
                Route::post('check-in/walk-in', [EventAttendanceController::class, 'walkIn'])->name('check-in.walk-in');
                Route::post('check-in/self', [EventAttendanceController::class, 'self'])->name('check-in.self');
                Route::get('join', [EventAttendanceController::class, 'join'])->name('join');
                Route::get('calendar', [CalendarController::class, 'event'])->name('calendar');
                Route::post('picture', [EventPictureController::class, 'store'])->name('picture.store');
                Route::delete('picture', [EventPictureController::class, 'destroy'])->name('picture.destroy');
                Route::post('report', [GroupSafetyController::class, 'reportEvent'])->middleware('throttle:group-report')->name('report');
                Route::post('end-series', [GroupEventController::class, 'endSeries'])->name('end-series');
                Route::post('postpone', [GroupEventController::class, 'postpone'])->name('postpone');
                Route::post('template', [EventTemplateController::class, 'store'])->name('template');
                Route::post('cancel', [GroupEventController::class, 'cancel'])->name('cancel');
                Route::delete('cancel', [GroupEventController::class, 'restore'])->name('restore');
                Route::get('follow-up', [GroupMessageController::class, 'followUp'])->name('follow-up.create');
                Route::post('follow-up', [GroupMessageController::class, 'followUpStore'])->name('follow-up.store');
                Route::get('message', [GroupMessageController::class, 'create'])->name('messages.create');
                Route::post('message', [GroupMessageController::class, 'store'])->name('messages.store');
                Route::post('response', [EventResponseController::class, 'store'])->name('respond');
                Route::put('responses/{response}', [EventResponseController::class, 'update'])->whereNumber('response')->name('responses.update');
                Route::delete('responses/{response}', [EventResponseController::class, 'destroy'])->whereNumber('response')->name('responses.destroy');
                Route::post('offer', [EventResponseController::class, 'claim'])->name('offer.claim');
                Route::post('responses/{response}/admit', [EventResponseController::class, 'admit'])->whereNumber('response')->name('responses.admit');
                Route::post('responses/{response}/move', [EventResponseController::class, 'move'])->whereNumber('response')->name('responses.move');
                Route::put('pin', [GroupEventController::class, 'pin'])->name('pin');
                Route::post('save', [SavedEventController::class, 'store'])->name('save');
                Route::delete('save', [SavedEventController::class, 'destroy'])->name('unsave');
                Route::post('guests', [EventGuestController::class, 'store'])->name('guests.store');
                Route::delete('guests/{guest}', [EventGuestController::class, 'destroy'])->whereNumber('guest')->name('guests.destroy');
                Route::post('invites', [EventInviteController::class, 'store'])->name('invites.store');
                Route::delete('invites/{invite}', [EventInviteController::class, 'destroy'])->whereNumber('invite')->name('invites.destroy');
                Route::post('feedback', [EventFeedbackController::class, 'store'])->name('feedback.store');
                Route::delete('feedback', [EventFeedbackController::class, 'destroy'])->name('feedback.destroy');
                Route::delete('feedback/{feedback}', [EventFeedbackController::class, 'remove'])->whereUuid('feedback')->name('feedback.remove');
                Route::post('feedback/{feedback}/report', [GroupSafetyController::class, 'reportFeedback'])->whereUuid('feedback')
                    ->middleware('throttle:group-report')->name('feedback.report');
                Route::get('flyer', [EventPrintController::class, 'flyer'])->name('flyer');
                Route::get('sign-in-sheet', [EventPrintController::class, 'sheet'])->name('sheet');
                Route::get('export', [GroupExportController::class, 'event'])->name('export');
            });

            Route::prefix('members/{membership}')->name('members.')->whereNumber('membership')->group(function () {
                Route::put('/', [GroupMemberController::class, 'update'])->name('update');
                Route::delete('/', [GroupMemberController::class, 'remove'])->name('remove');
                Route::post('ban', [GroupMemberController::class, 'ban'])->name('ban');
                Route::delete('ban', [GroupMemberController::class, 'unban'])->name('unban');
                Route::post('ownership', [GroupMemberController::class, 'offer'])->name('offer');
                Route::post('block', [GroupSafetyController::class, 'block'])->name('block');
                Route::post('report', [GroupSafetyController::class, 'reportMember'])->middleware('throttle:group-report')->name('report');
            });
        });
        Route::delete('groups/{group:slug}/templates/{template}', [EventTemplateController::class, 'destroy'])->whereNumber('template')->name('groups.templates.destroy');
        Route::get('groups/{group:slug}/invitations', [GroupInvitationController::class, 'index'])->name('groups.invitations.index');
        Route::post('groups/{group:slug}/invitations', [GroupInvitationController::class, 'store'])->middleware('throttle:group-invite')->name('groups.invitations.store');
        Route::post('groups/{group:slug}/invitations/bulk', [GroupInvitationController::class, 'bulk'])->middleware('throttle:group-invite')->name('groups.invitations.bulk');
        Route::delete('groups/{group:slug}/invitations/{invitation}', [GroupInvitationController::class, 'destroy'])->whereNumber('invitation')->name('groups.invitations.destroy');
    });

    Route::prefix('admin/reports')->name('admin.reports.')->middleware('role:administrator')->group(function () {
        Route::get('/', [AdminReportController::class, 'index'])->name('index');
        Route::get('{report}', [AdminReportController::class, 'show'])->whereNumber('report')->name('show');
        Route::put('{report}', [AdminReportController::class, 'update'])->whereNumber('report')->name('update');
    });

    // Held posts and the safety settings: administrators, and anyone given the permissions moderation.review (queue and history)
    // and moderation.configure (settings).
    Route::prefix('admin/safety')->name('admin.safety.')->group(function () {
        Route::middleware('safety:review')->group(function () {
            Route::redirect('/', '/admin/safety/queue');
            Route::get('queue', [SafetyQueueController::class, 'index'])->name('queue');
            Route::post('queue/bulk', [SafetyQueueController::class, 'bulk'])->name('queue.bulk');
            Route::post('queue/{hold}/approve', [SafetyQueueController::class, 'approve'])->whereNumber('hold')->name('queue.approve');
            Route::post('queue/{hold}/reject', [SafetyQueueController::class, 'reject'])->whereNumber('hold')->name('queue.reject');
            Route::post('queue/{hold}/reopen', [SafetyQueueController::class, 'reopen'])->whereNumber('hold')->name('queue.reopen');
            Route::get('history', [SafetyHistoryController::class, 'index'])->name('history');
        });
        Route::middleware('safety:configure')->group(function () {
            Route::get('settings', [SafetySettingsController::class, 'show'])->name('settings');
            Route::put('settings/limits', [SafetySettingsController::class, 'updateLimits'])->name('settings.limits');
            Route::put('settings/contact', [SafetySettingsController::class, 'updateContact'])->name('settings.contact');
            Route::post('settings/test', [SafetySettingsController::class, 'test'])->name('settings.test');
            Route::post('settings/reset/{part}', [SafetySettingsController::class, 'reset'])->name('settings.reset');
            Route::post('settings/restore/{entry}', [SafetySettingsController::class, 'restore'])->whereNumber('entry')->name('settings.restore');
        });
    });

    // The emails the site sends, each shown with sample data, and the words of those that can be changed.
    Route::prefix('admin/emails')->name('admin.emails.')->middleware('role:administrator')->group(function () {
        Route::get('/', [EmailController::class, 'index'])->name('index');
        Route::get('phrases', [EmailWordingController::class, 'phrases'])->name('phrases');
        Route::get('export', [EmailWordingController::class, 'export'])->name('export');
        Route::prefix('edit/{entry}')->name('wording.')->group(function () {
            Route::get('/', [EmailWordingController::class, 'edit'])->name('edit');
            Route::post('preview', [EmailWordingController::class, 'preview'])->name('preview');
            Route::put('draft', [EmailWordingController::class, 'save'])->name('save');
            Route::delete('draft', [EmailWordingController::class, 'discard'])->name('discard');
            Route::post('publish', [EmailWordingController::class, 'publish'])->name('publish');
            Route::post('original', [EmailWordingController::class, 'original'])->name('original');
            Route::post('restore', [EmailWordingController::class, 'restore'])->name('restore');
            Route::post('test', [EmailWordingController::class, 'test'])->middleware('throttle:10,10')->name('test');
        });
        Route::get('{key}', [EmailController::class, 'show'])->name('show');
        Route::put('{key}/switch', [EmailController::class, 'switch'])->name('switch');
    });

    Route::prefix('admin/photos')->name('admin.photos.')->middleware('role:administrator')->group(function () {
        Route::get('/', [RemovedPhotoController::class, 'index'])->name('index');
        Route::get('{uuid}/{size}', [RemovedPhotoController::class, 'image'])->name('image');
        Route::post('delete', [RemovedPhotoController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('admin/attendance')->name('admin.attendance.')->middleware('role:administrator')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('events.csv', [AttendanceController::class, 'eventsCsv'])->name('events-csv');
        Route::get('marks.csv', [AttendanceController::class, 'marksCsv'])->name('marks-csv');
        Route::get('event/{event}', [AttendanceController::class, 'show'])->whereNumber('event')->name('show');
        Route::post('event/{event}/delete', [AttendanceController::class, 'destroyEvent'])->whereNumber('event')->name('destroy-event');
        Route::post('group/{group}/delete', [AttendanceController::class, 'destroyGroup'])->whereNumber('group')->name('destroy-group');
    });

    Route::prefix('admin/groups')->name('admin.groups.')->middleware('role:administrator')->group(function () {
        Route::get('/', [AdminGroupController::class, 'index'])->name('index');
        Route::get('applications', [AdminGroupApplicationsController::class, 'index'])->name('applications.index');
        Route::get('applications/{application}', [AdminGroupApplicationsController::class, 'show'])->whereNumber('application')->name('applications.show');
        Route::get('applications/{application}/answers', [AdminGroupApplicationsController::class, 'answers'])->whereNumber('application')->name('applications.answers');
        Route::get('create', [AdminGroupController::class, 'create'])->name('create');
        Route::post('/', [AdminGroupController::class, 'store'])->name('store');
        Route::get('{group}', [AdminGroupController::class, 'edit'])->whereNumber('group')->name('edit');
        Route::put('{group}', [AdminGroupController::class, 'update'])->whereNumber('group')->name('update');
        Route::post('{group}/members', [AdminGroupController::class, 'appoint'])->whereNumber('group')->name('members.store');
        Route::delete('{group}/members/{membership}', [AdminGroupController::class, 'removeMember'])->whereNumber(['group', 'membership'])->name('members.destroy');
    });

    Route::get('dashboard', DashboardController::class)->name('dashboard');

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
    Route::prefix('manage/markets')->name('markets.manage.')->middleware('collection:markets')->group(function () {
        Route::get('/', [MarketController::class, 'index'])->name('index');
        Route::get('create', [MarketController::class, 'create'])->name('create');
        Route::post('/', [MarketController::class, 'store'])->name('store');
        Route::get('{market}', [MarketController::class, 'edit'])->whereNumber('market')->name('edit');
        Route::put('{market}', [MarketController::class, 'update'])->whereNumber('market')->name('update');
        Route::post('{market}/checked', [MarketController::class, 'checked'])->whereNumber('market')->name('checked');
        Route::post('{market}/remind', [MarketController::class, 'remind'])->whereNumber('market')->middleware('role:administrator')->name('remind');
        Route::post('bulk', [MarketController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [MarketController::class, 'review'])->whereNumber('record')->name('review');
        Route::post('{record}/pictures', [PlacePictureController::class, 'store'])->whereNumber('record')->defaults('type', 'market')->name('pictures.store');
        Route::put('pictures/{picture}', [PlacePictureController::class, 'update'])->whereNumber('picture')->defaults('type', 'market')->name('pictures.update');
        Route::post('pictures/{picture}/main', [PlacePictureController::class, 'main'])->whereNumber('picture')->defaults('type', 'market')->name('pictures.main');
        Route::post('pictures/{picture}/move', [PlacePictureController::class, 'move'])->whereNumber('picture')->defaults('type', 'market')->name('pictures.move');
        Route::delete('pictures/{picture}', [PlacePictureController::class, 'destroy'])->whereNumber('picture')->defaults('type', 'market')->name('pictures.destroy');
    });

    // Museums: administrators and editors. The cards and pages are at /museums.
    Route::prefix('manage/museums')->name('museums.manage.')->middleware('collection:museums')->group(function () {
        Route::get('/', [MuseumController::class, 'index'])->name('index');
        Route::get('create', [MuseumController::class, 'create'])->name('create');
        Route::post('/', [MuseumController::class, 'store'])->name('store');
        Route::get('{listing}', [MuseumController::class, 'edit'])->whereNumber('listing')->name('edit');
        Route::put('{listing}', [MuseumController::class, 'update'])->whereNumber('listing')->name('update');
        Route::post('{listing}/checked', [MuseumController::class, 'checked'])->whereNumber('listing')->name('checked');
        Route::post('bulk', [MuseumController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [MuseumController::class, 'review'])->whereNumber('record')->name('review');
        Route::post('{listing}/pictures', [MuseumPictureController::class, 'store'])->whereNumber('listing')->name('pictures.store');
        Route::put('pictures/{picture}', [MuseumPictureController::class, 'update'])->whereNumber('picture')->name('pictures.update');
        Route::post('pictures/{picture}/main', [MuseumPictureController::class, 'main'])->whereNumber('picture')->name('pictures.main');
        Route::post('pictures/{picture}/move', [MuseumPictureController::class, 'move'])->whereNumber('picture')->name('pictures.move');
        Route::delete('pictures/{picture}', [MuseumPictureController::class, 'destroy'])->whereNumber('picture')->name('pictures.destroy');
    });

    // The only download of a collection's records: administrators, after confirming their password; every download is logged.
    Route::get('manage/{collection}/export', CollectionExportController::class)->whereIn('collection', Collections::keys())->middleware(['permission:data.export', 'password.confirm'])->name('collections.export');

    // Art galleries: administrators and editors. Records come in by the import (`galleries:import`) or the Add screen; the cards and pages are at /galleries.
    Route::prefix('manage/galleries')->name('galleries.manage.')->middleware('collection:galleries')->group(function () {
        Route::get('/', [GalleryController::class, 'index'])->name('index');
        Route::get('create', [GalleryController::class, 'create'])->name('create');
        Route::post('/', [GalleryController::class, 'store'])->name('store');
        Route::get('{gallery}', [GalleryController::class, 'edit'])->whereNumber('gallery')->name('edit');
        Route::put('{gallery}', [GalleryController::class, 'update'])->whereNumber('gallery')->name('update');
        Route::post('{gallery}/checked', [GalleryController::class, 'checked'])->whereNumber('gallery')->name('checked');
        Route::post('bulk', [GalleryController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [GalleryController::class, 'review'])->whereNumber('record')->name('review');
        Route::post('{record}/pictures', [PlacePictureController::class, 'store'])->whereNumber('record')->defaults('type', 'gallery')->name('pictures.store');
        Route::put('pictures/{picture}', [PlacePictureController::class, 'update'])->whereNumber('picture')->defaults('type', 'gallery')->name('pictures.update');
        Route::post('pictures/{picture}/main', [PlacePictureController::class, 'main'])->whereNumber('picture')->defaults('type', 'gallery')->name('pictures.main');
        Route::post('pictures/{picture}/move', [PlacePictureController::class, 'move'])->whereNumber('picture')->defaults('type', 'gallery')->name('pictures.move');
        Route::delete('pictures/{picture}', [PlacePictureController::class, 'destroy'])->whereNumber('picture')->defaults('type', 'gallery')->name('pictures.destroy');
    });

    // Find Help: administrators and editors. Records come in by the import (`help:import`) or the Add screen; the cards and pages are at /find-help.
    Route::prefix('manage/find-help')->name('findhelp.manage.')->middleware('collection:find-help')->group(function () {
        Route::get('/', [HelpResourceController::class, 'index'])->name('index');
        Route::get('reports', [HelpReportAdminController::class, 'index'])->name('reports');
        Route::post('reports/{report}/handled', [HelpReportAdminController::class, 'handled'])->whereNumber('report')->name('reports.handled');
        Route::get('create', [HelpResourceController::class, 'create'])->name('create');
        Route::post('/', [HelpResourceController::class, 'store'])->name('store');
        Route::get('{resource}', [HelpResourceController::class, 'edit'])->whereNumber('resource')->name('edit');
        Route::put('{resource}', [HelpResourceController::class, 'update'])->whereNumber('resource')->name('update');
        Route::post('{resource}/checked', [HelpResourceController::class, 'checked'])->whereNumber('resource')->name('checked');
        Route::post('bulk', [HelpResourceController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [HelpResourceController::class, 'review'])->whereNumber('record')->name('review');
    });

    // Lead a Group: administrators and editors. Guides come in by the import (`leader-guides:import`) or the Add screen; the pages are at /lead-a-group.
    Route::prefix('manage/lead-a-group')->name('lead.manage.')->middleware('collection:lead-a-group')->group(function () {
        Route::get('/', [LeaderGuideController::class, 'index'])->name('index');
        Route::get('create', [LeaderGuideController::class, 'create'])->name('create');
        Route::post('/', [LeaderGuideController::class, 'store'])->name('store');
        Route::get('{guide}', [LeaderGuideController::class, 'edit'])->whereNumber('guide')->name('edit');
        Route::put('{guide}', [LeaderGuideController::class, 'update'])->whereNumber('guide')->name('update');
        Route::post('{guide}/checked', [LeaderGuideController::class, 'checked'])->whereNumber('guide')->name('checked');
        Route::post('bulk', [LeaderGuideController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [LeaderGuideController::class, 'review'])->whereNumber('record')->name('review');
    });

    // Outdoors: administrators and editors. Places come in by the import (`outings:import`) or the Add screen; the cards and pages are at /outdoors.
    Route::prefix('manage/outdoors')->name('outdoors.manage.')->middleware('collection:outdoors')->group(function () {
        Route::get('/', [OutingController::class, 'index'])->name('index');
        Route::get('create', [OutingController::class, 'create'])->name('create');
        Route::post('/', [OutingController::class, 'store'])->name('store');
        Route::get('{outing}', [OutingController::class, 'edit'])->whereNumber('outing')->name('edit');
        Route::put('{outing}', [OutingController::class, 'update'])->whereNumber('outing')->name('update');
        Route::post('{outing}/checked', [OutingController::class, 'checked'])->whereNumber('outing')->name('checked');
        Route::post('bulk', [OutingController::class, 'bulk'])->name('bulk');
        Route::post('{record}/review', [OutingController::class, 'review'])->whereNumber('record')->name('review');
        Route::post('{record}/pictures', [PlacePictureController::class, 'store'])->whereNumber('record')->defaults('type', 'outing')->name('pictures.store');
        Route::put('pictures/{picture}', [PlacePictureController::class, 'update'])->whereNumber('picture')->defaults('type', 'outing')->name('pictures.update');
        Route::post('pictures/{picture}/main', [PlacePictureController::class, 'main'])->whereNumber('picture')->defaults('type', 'outing')->name('pictures.main');
        Route::post('pictures/{picture}/move', [PlacePictureController::class, 'move'])->whereNumber('picture')->defaults('type', 'outing')->name('pictures.move');
        Route::delete('pictures/{picture}', [PlacePictureController::class, 'destroy'])->whereNumber('picture')->defaults('type', 'outing')->name('pictures.destroy');
    });

    // A market's manager: only the markets they are assigned to (the controller returns 404 for any other).
    Route::prefix('my-markets')->name('my-markets.')->middleware('permission:market-page.edit')->group(function () {
        Route::get('/', [MarketManagerController::class, 'index'])->name('index');
        Route::get('{market}', [MarketManagerController::class, 'edit'])->whereNumber('market')->name('edit');
        Route::put('{market}', [MarketManagerController::class, 'update'])->whereNumber('market')->name('update');
        Route::post('{market}/checked', [MarketManagerController::class, 'checked'])->whereNumber('market')->name('checked');
        Route::post('{market}/pictures', [MarketManagerController::class, 'addPicture'])->whereNumber('market')->name('pictures.store');
    });

    // An organization's manager: only the events and profile of the organizations they are assigned to (404 for any other).
    Route::prefix('my-organization')->name('my-organization.')->middleware('permission:organization-events.edit')->group(function () {
        Route::get('/', [ManagerEventController::class, 'index'])->name('index');
        Route::get('{organization}/events/create', [ManagerEventController::class, 'create'])->whereNumber('organization')->name('events.create');
        Route::post('{organization}/events', [ManagerEventController::class, 'store'])->whereNumber('organization')->name('events.store');
        Route::get('{organization}/profile', [ManagerEventController::class, 'profile'])->whereNumber('organization')->name('profile');
        Route::put('{organization}/profile', [ManagerEventController::class, 'updateProfile'])->whereNumber('organization')->name('profile.update');
        Route::get('events/{event}', [ManagerEventController::class, 'edit'])->whereNumber('event')->name('events.edit');
        Route::put('events/{event}', [ManagerEventController::class, 'update'])->whereNumber('event')->name('events.update');
        Route::post('events/{event}/feed-value', [ManagerEventController::class, 'useFeedValue'])->whereNumber('event')->name('events.feed-value');
        Route::post('events/{event}/withdraw', [ManagerEventController::class, 'withdraw'])->whereNumber('event')->name('events.withdraw');
        Route::post('events/{event}/restore', [ManagerEventController::class, 'restore'])->whereNumber('event')->name('events.restore');
    });

    // The art section's dashboard: administrators and editors. Kept outside /admin, which stays administrator-only.
    // The artworks follow the review workflow and the collection's own access; the artists, shows and changes keep `art.manage`.
    Route::prefix('manage/arts')->name('arts.')->middleware('collection:public-art')->group(function () {
        Route::get('artworks', [ArtworkController::class, 'index'])->name('artworks.index');
        Route::get('artworks/create', [ArtworkController::class, 'create'])->name('artworks.create');
        Route::post('artworks', [ArtworkController::class, 'store'])->name('artworks.store');
        Route::get('artworks/{artwork}/edit', [ArtworkController::class, 'edit'])->whereNumber('artwork')->name('artworks.edit');
        Route::put('artworks/{artwork}', [ArtworkController::class, 'update'])->whereNumber('artwork')->name('artworks.update');
        Route::post('artworks/{artwork}/checked', [ArtworkController::class, 'checked'])->whereNumber('artwork')->name('artworks.checked');
        Route::post('artworks/bulk', [ArtworkController::class, 'bulk'])->name('artworks.bulk');
        Route::post('artworks/{record}/review', [ArtworkController::class, 'review'])->whereNumber('record')->name('artworks.review');
    });

    // A picture belongs to an artwork or an artist: a person who may edit the artworks or manage art may add and change pictures.
    Route::prefix('manage/arts')->name('arts.')->middleware('collection:public-art,art.manage')->group(function () {
        Route::post('pictures', [PictureController::class, 'store'])->name('pictures.store');
        Route::put('pictures/{picture}', [PictureController::class, 'update'])->whereNumber('picture')->name('pictures.update');
        Route::delete('pictures/{picture}', [PictureController::class, 'destroy'])->whereNumber('picture')->name('pictures.destroy');
        Route::post('pictures/{picture}/main', [PictureController::class, 'main'])->whereNumber('picture')->name('pictures.main');
    });

    Route::prefix('manage/arts')->name('arts.')->middleware('permission:art.manage')->group(function () {
        Route::get('artists', [ArtistController::class, 'index'])->name('artists.index');
        Route::get('artists/create', [ArtistController::class, 'create'])->name('artists.create');
        Route::post('artists', [ArtistController::class, 'store'])->name('artists.store');
        Route::get('artists/{artist}/edit', [ArtistController::class, 'edit'])->whereNumber('artist')->name('artists.edit');
        Route::put('artists/{artist}', [ArtistController::class, 'update'])->whereNumber('artist')->name('artists.update');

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

        Route::get('picture-rights', [PictureRightsController::class, 'index'])->name('picture-rights.index');
        Route::post('picture-rights/bulk', [PictureRightsController::class, 'bulk'])->name('picture-rights.bulk');
        Route::get('picture-rights/export', [PictureRightsController::class, 'export'])->middleware('password.confirm')->name('picture-rights.export');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/resend', [UserController::class, 'resend'])->name('users.resend');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/remove', [UserController::class, 'remove'])->name('users.remove');
        Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::delete('users/{user}/suspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');
        Route::post('users/{user}/assignments', [UserAssignmentController::class, 'store'])->name('users.assignments.store');
        Route::put('users/{user}/assignments/{channel}', [UserAssignmentController::class, 'update'])->name('users.assignments.update');
        Route::delete('users/{user}/assignments/{channel}', [UserAssignmentController::class, 'destroy'])->name('users.assignments.destroy');
        Route::put('users/{user}/permissions', [UserPermissionController::class, 'update'])->name('users.permissions.update');
        Route::put('users/{user}/safety-powers', [UserSafetyPowersController::class, 'update'])->name('users.safety-powers.update');
        Route::put('users/{user}/collections', [UserCollectionAccessController::class, 'update'])->name('users.collections.update');
        Route::post('users/{user}/markets', [UserMarketController::class, 'store'])->name('users.markets.store');
        Route::delete('users/{user}/markets/{market}', [UserMarketController::class, 'destroy'])->whereNumber('market')->name('users.markets.destroy');
        Route::post('users/{user}/organizations', [UserOrganizationController::class, 'store'])->name('users.organizations.store');
        Route::delete('users/{user}/organizations/{organization}', [UserOrganizationController::class, 'destroy'])->whereNumber('organization')->name('users.organizations.destroy');

        Route::get('submissions', [SubmissionModerationController::class, 'index'])->name('submissions.index');
        Route::post('submissions/bulk', [SubmissionModerationController::class, 'bulk'])->name('submissions.bulk');
    });
});

// The group directory and a group's page are open to anyone: what each shows depends on who is asking. The
// invite-only gate still applies. Registered after the signed-in routes, so that words such as "calendar" are
// not taken for a group.
Route::get('groups', GroupsHomeController::class)->name('groups.index');
// The short address that goes in print and messages, and the list of public pages for search engines.
Route::get('g/{slug}', fn (string $slug) => redirect()->route('groups.show', $slug))->where('slug', '[a-z0-9-]+')->name('groups.short');
Route::get('sitemap-groups.xml', GroupSitemapController::class)->name('groups.sitemap');
Route::get('hosts/{key}', PublicHostController::class)->where('key', '[a-f0-9]{20}')->name('groups.host');
Route::get('groups/{group}', [GroupController::class, 'show'])->name('groups.show');
Route::get('groups/{group}/calendar.ics', [PublicEventController::class, 'feed'])->name('groups.public-calendar');
Route::get('groups/{group}/events/{uuid}', [GroupEventController::class, 'show'])->whereUuid('uuid')->name('groups.events.show');
Route::get('groups/{group}/events/{uuid}/public.ics', [PublicEventController::class, 'calendar'])->whereUuid('uuid')->name('groups.events.public-calendar');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Last: answers an address no other route does. It serves a page made in the editor, or is a 404, so an unknown address
// (and /register, which has no route) stays a 404. ResolveMadePage decides this before a session is started.
Route::fallback([PublicPageController::class, 'made'])->middleware(ResolveMadePage::class);
