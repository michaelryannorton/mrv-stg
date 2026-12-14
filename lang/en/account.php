<?php

// Text the server writes about a person's own account.

return [
    'suspended' => 'This account is suspended.',
    'email_changed' => 'Your email address was changed.',
    'email_link_stale' => 'That link can no longer be used. Ask for the change again.',
    'email_asked_too_often' => 'You have asked to change your address several times. Try again in an hour.',

    'mail' => [
        'greeting' => 'Hello,',
        'sign_off' => 'Mojave River Valley',
        'confirm_new' => [
            'subject' => 'Confirm your new email address',
            'intro' => 'An account on Mojave River Valley asked to use this address.',
            'action' => 'Confirm this address',
            'works' => 'Sign in with your current address if asked. The link works for :hours hours.',
            'ignore' => 'If that was not you, ignore this email. Nothing changes without this step.',
        ],
        'in_use' => [
            'subject' => 'This address already has an account',
            'intro' => 'This address was entered as a new address for an account on Mojave River Valley. It already has an account of its own, so nothing was changed.',
            'action' => 'Sign in',
        ],
        'change_requested' => [
            'subject' => 'A new email address was asked for',
            'intro' => 'Your account on Mojave River Valley asked to change its email address to :email.',
            'later' => 'It changes only after that address is confirmed.',
            'not_you' => 'If you did not ask for this, sign in, cancel the change under Settings and set a new password.',
            'action' => 'Open settings',
        ],
    ],
];
