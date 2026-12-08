<?php

namespace App\Services;

use App\Models\HolidaySubmission;
use App\Models\User;
use App\Notifications\HolidaySignupWaiting;

/** Tells the administrators there is something to review. A send that fails is reported and does not block the sender. */
class HolidayMail
{
    /**
     * One email when something starts waiting, not one per signup; a change or removal request always sends, since it
     * can be about an address on a public map.
     */
    public function received(HolidaySubmission $submission): void
    {
        $change = $submission->kind === 'change';
        if (! $change && HolidaySubmission::where('status', HolidaySubmission::WAITING)->whereKeyNot($submission->id)->exists()) {
            return;
        }

        User::role('administrator')->get()
            ->reject(fn (User $user) => $user->isPending())
            ->each(fn (User $user) => rescue(fn () => $user->notify(new HolidaySignupWaiting($change))));
    }
}
