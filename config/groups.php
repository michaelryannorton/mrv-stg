<?php

/*
|--------------------------------------------------------------------------
| Groups
|--------------------------------------------------------------------------
|
| The Groups section of the Community app. While 'enabled' is off, only an administrator can open
| it, so the code can be deployed before anyone else sees it. It is on by default in local
| development and off everywhere else; set GROUPS_ENABLED=true on a server copy to open it.
|
*/

return [
    'enabled' => (bool) env('GROUPS_ENABLED', env('APP_ENV') === 'local'),

    // The version of the terms a person accepts when they join. Change it when the text in
    // resources/markdown/groups/ changes. The text there is a placeholder: do not switch Groups on
    // where real people can join until it is replaced.
    'terms_version' => 'placeholder-2026-12-13',

    // Whether the address a leader typed for an event is sent to the geocoding service (Geocodio) so the event can show
    // a map link to the members who are told the address. Off until Michael decides it: a typed address can be a home.
    'locate_typed_places' => (bool) env('GROUPS_LOCATE_TYPED_PLACES', false),

    // Email about events. A run sends at most this many, and no more than the daily limit goes out in a Pacific day,
    // so that a mistake or a very large group cannot use up what the mail service allows.
    'mail_per_run' => 20,
    'mail_daily_limit' => (int) env('GROUPS_MAIL_DAILY_LIMIT', 200),

    // How many more may go in a day once that limit is reached, for news that an event is cancelled, postponed, moved,
    // changed or back on. A number of its own, so that a fault cannot send without end.
    'mail_daily_extra_for_changes' => (int) env('GROUPS_MAIL_DAILY_EXTRA_FOR_CHANGES', 300),
];
