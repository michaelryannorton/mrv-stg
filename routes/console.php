<?php

use App\Http\Controllers\StatusHealthController;
use App\Support\Groups\EventGuests;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupClosing;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use App\Support\Groups\RepeatingEvents;
use App\Support\Groups\TopicSchedules;
use App\Support\Safety\ContentHolds;
use App\Support\ScheduleMinutes;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// withoutOverlapping() is this app's equivalent of the flock()-based overlap protection every
// cron script in the main mrv.org project requires — a second invocation exits immediately
// rather than piling up. See the "Scheduling" section of the Laravel staging setup plan for how
// this gets triggered without adding a second crontab line.
//
// The two onSuccess/onFailure lines send the Healthchecks.io heartbeat (URL in STATUS_HEALTH_HEARTBEAT_INGEST_ICS; nothing is
// sent while it is empty). The controller's wrapper is used, not pingOnSuccess(): the framework's own ping waits up to 30 seconds
// and catches only some exceptions. A success ping means the command ran; the command exits 0 even when every feed failed, so
// ingest_ics_age and sources_failing in the health report are what show the feeds working.
// Minutes (logs/2026 1122 1626 Plan E): the scheduler could not start the child process at :00 and :30 when several jobs started
// together ("proc_open(): Fork failed: Resource temporarily unavailable"), so each copy runs twice an hour at its own minutes,
// apart from the hourly jobs in api/cron/schedule.php and from the other copy. Production :12 and :42, every other environment :17 and :47.
Schedule::command('ingest:ics')->cron(ScheduleMinutes::ingestCron(app()->environment()))->withoutOverlapping()
    ->onSuccess(StatusHealthController::heartbeat('ingest_ics'))
    ->onFailure(StatusHealthController::heartbeat('ingest_ics', failed: true));

// The chambers, library and museum feeds (Michael, 2026-11-27), four times a day. A run that is still
// going stops a second one; the lock is dropped after two hours if a run was killed. A feed that fails
// records its error on the source, which sources_failing reports.
Schedule::command('ingest:feeds')->cron(ScheduleMinutes::feedsCron(app()->environment()))->withoutOverlapping(120);

// Coordinates for the places of newly collected events, a few minutes after the collectors. It asks the
// geocoder only about addresses not asked before, so most runs make no request.
Schedule::command('places:locate')->cron(ScheduleMinutes::placesCron(app()->environment()))->withoutOverlapping(30);

// The Holiday Light Tour's places, from the organizers' Google map, only in the weeks around the season.
Schedule::command('holiday:sync')->cron(ScheduleMinutes::holidayCron(app()->environment()))->withoutOverlapping(15)
    ->when(fn () => config('services.holiday_lights.enabled') && in_array(now('America/Los_Angeles')->month, [11, 12, 1], true));

// Once a day, at 08:07 Pacific (08:00 failed to start its process on 2026-11-22; see above) whatever the app's own time zone is, an email to the administrators if
// public event submissions are waiting for review; nothing is sent when none are (Michael, 2026-11-20).
Schedule::command('submissions:notify-pending')->dailyAt('08:07')->timezone('America/Los_Angeles')->withoutOverlapping();

// Once a day, the reports in Groups that are still waiting; nothing is sent when there are none. Off with Groups.
Schedule::command('groups:notify-open-reports')->dailyAt('08:12')->timezone('America/Los_Angeles')->withoutOverlapping()
    ->when(fn () => config('groups.enabled'));

// Email about group events. Reminders are queued in the scheduler's own process; the sending command is started only
// when something is waiting, so an idle day starts no process. Each run sends a few, within the daily limit.
// The switch goes in when(), not in the job: a job that returns false is logged as a failed one.
Schedule::call(fn () => GroupNotices::queueReminders())
    ->hourlyAt(21)->name('group-reminders')->withoutOverlapping(10)
    ->when(fn () => config('groups.enabled'));
Schedule::command('groups:send-mail')->cron('4-59/5 * * * *')->withoutOverlapping(10)
    ->when(fn () => config('groups.enabled') && GroupNotices::hasWaiting());

// Those who review held posts are emailed once an hour, when something is waiting that they have not been told of, and once a
// day while items remain. The message gives a count and a link and never what was written.
Schedule::call(fn () => ContentHolds::tellReviewersHourly())
    ->hourlyAt(47)->name('safety-held-mail')->withoutOverlapping(10)
    ->when(fn () => config('groups.enabled'));

// Repeating group events: once a day, the dates that have come within reach are made, in the scheduler's own process.
Schedule::call(fn () => GroupClosing::run())
    ->hourlyAt(37)->name('group-closing')->withoutOverlapping(10);

// Drafts that were given a day to go out are published, and the names of guests a leader added are deleted after ninety days.
Schedule::call(fn () => GroupEvents::publishDue())
    ->everyTenMinutes()->name('group-publish')->withoutOverlapping(10)
    ->when(fn () => config('groups.enabled'));
Schedule::call(fn () => app(Invitations::class)->followUps())
    ->dailyAt('09:17')->timezone('America/Los_Angeles')->name('group-invite-followups')->withoutOverlapping(30)
    ->when(fn () => config('groups.enabled'));
Schedule::command('groups:locate-events')
    ->everyThirtyMinutes()->name('group-locate-events')->withoutOverlapping(30)
    ->when(fn () => config('groups.enabled') && config('groups.locate_typed_places'));
Schedule::call(fn () => TopicSchedules::publishDue())
    ->everyTenMinutes()->timezone('America/Los_Angeles')->name('group-topic-schedules')->withoutOverlapping(30)
    ->when(fn () => config('groups.enabled'));
Schedule::call(fn () => TopicSchedules::archiveOld())
    ->dailyAt('03:53')->timezone('America/Los_Angeles')->name('group-archive-event-topics')->withoutOverlapping(60)
    ->when(fn () => config('groups.enabled'));
Schedule::call(fn () => EventResponses::expireOffers())
    ->everyTenMinutes()->name('group-offers')->withoutOverlapping(10)
    ->when(fn () => config('groups.enabled'));
Schedule::call(fn () => EventGuests::purge())
    ->dailyAt('03:41')->timezone('America/Los_Angeles')->name('group-guest-names')->withoutOverlapping(10);

Schedule::call(fn () => RepeatingEvents::extendAll())
    ->dailyAt('03:26')->timezone('America/Los_Angeles')->name('group-series')->withoutOverlapping(30)
    ->when(fn () => config('groups.enabled'));

// The status dashboard's scheduler marker: the health endpoint reports how long ago this last ran.
Schedule::call(fn () => StatusHealthController::recordSchedulerRun())
    ->everyMinute()
    ->name('status-health-scheduler');
