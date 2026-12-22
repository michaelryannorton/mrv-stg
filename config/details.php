<?php

/*
|--------------------------------------------------------------------------
| Reminders to confirm details
|--------------------------------------------------------------------------
|
| See decisions/2026-12-21-details-reminder-email.md. Nothing here sends mail by itself: `php artisan details:remind
| --send` does, and it is not scheduled.
*/

return [
    // A record whose details were last checked longer ago than this, or never, is due for a reminder.
    'stale_days' => 90,
    // The same person is not asked about the same record again within this many days.
    'repeat_days' => 30,
    // How long the link in the email keeps working. It signs the person in and can be used again within this time, so
    // that a mail program that opens it first does not use it up.
    'link_days' => 3,
    // The most reminders one run sends.
    'per_run' => 20,
];
