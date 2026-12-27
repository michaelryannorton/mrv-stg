<?php

namespace App\Support\Dashboard;

use App\Http\Controllers\Admin\EventModerationController;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\ContentHold;
use App\Models\Event;
use App\Models\HolidaySubmission;
use App\Models\PublicSubmission;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\MemberAccess;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\SafetyAccess;

/**
 * How much waits in the site-wide queues a person works. A queue the person cannot open is left out, so the same
 * answer serves the sidebar's counts and the dashboard's cards.
 */
class Waiting
{
    /** @return array<string, int> any of events, submissions, reports, held, art, holiday */
    public static function queues(User $user): array
    {
        $admin = $user->hasRole('administrator');
        $staff = $admin || $user->hasRole('editor');
        $counts = [];

        if ($admin) {
            $counts['events'] = Event::query()->whereIn('editorial_status', EventModerationController::PENDING)->upcoming()->count();
            $counts['submissions'] = PublicSubmission::where('status', 'pending')->count();
            if (MemberAccess::maySeeGroups($user)) {
                $counts['reports'] = Report::whereIn('status', Report::WAITING)->count();
            }
        }
        if (SafetyAccess::review($user)) {
            $counts['held'] = ContentHolds::queue()->where('status', ContentHold::PENDING)->count();
        }
        if ($user->can('art.manage')) {
            $counts['art'] = ArtistChange::where('status', 'pending')->count()
                + ArtPicture::where('in_review', true)->count()
                + ArtShow::awaiting()->count();
        }
        if ($staff && config('services.holiday_lights.enabled')) {
            $counts['holiday'] = HolidaySubmission::where('status', HolidaySubmission::WAITING)->count();
        }

        return $counts;
    }
}
