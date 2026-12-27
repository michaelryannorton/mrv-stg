<?php

/*
| Defaults for the site's safety limits and screening rules. An administrator's saved values (the `safety` row of
| site_settings, changed from Admin > Safety > Settings) replace these, number by number; see App\Support\Safety\SafetySettings.
| None of these numbers is shown to members: a refusal says only that they are doing that too often and when to try again.
*/

return [
    'limits' => [
        // How many posts of each kind one person may make. burst: the most that can be made at once, and the most that
        // can ever be saved up. refill_seconds: one more is allowed this often after that. per_hour and per_day: counted
        // from the posts themselves, so they cannot be saved up or reset.
        'tiers' => [
            'new' => [
                'topic' => ['burst' => 1, 'refill_seconds' => 900, 'per_hour' => 4, 'per_day' => 5],
                'reply' => ['burst' => 4, 'refill_seconds' => 30, 'per_hour' => 30, 'per_day' => 100],
                'photo' => ['burst' => 3, 'refill_seconds' => 60, 'per_hour' => 20, 'per_day' => 60],
            ],
            'established' => [
                'topic' => ['burst' => 2, 'refill_seconds' => 300, 'per_hour' => 8, 'per_day' => 15],
                'reply' => ['burst' => 6, 'refill_seconds' => 10, 'per_hour' => 60, 'per_day' => 300],
                'photo' => ['burst' => 5, 'refill_seconds' => 30, 'per_hour' => 40, 'per_day' => 120],
            ],
            'trusted' => [
                'topic' => ['burst' => 3, 'refill_seconds' => 120, 'per_hour' => 20, 'per_day' => 40],
                'reply' => ['burst' => 8, 'refill_seconds' => 5, 'per_hour' => 200, 'per_day' => 800],
                'photo' => ['burst' => 8, 'refill_seconds' => 15, 'per_hour' => 80, 'per_day' => 300],
            ],
        ],

        // What moves an account up a tier. A post is kept when it was not removed and is not waiting. An action against
        // the account (a removal, a refused post, a pause) within strike_days moves it down one tier.
        'thresholds' => [
            'established_days' => 7,
            'established_posts' => 5,
            'trusted_days' => 30,
            'trusted_posts' => 25,
            'strike_days' => 90,
        ],

        // The longest a refusal ever asks someone to wait, however often they were refused in a row.
        'longest_wait_seconds' => 900,

        // The same text, at least this many characters long, posted twice by one person within this many minutes.
        'duplicate_minutes' => 60,
        'duplicate_min_length' => 25,
    ],

    // Joining with a code, before there is an account.
    'join' => [
        'per_address_hour' => 30,
        'per_email_hour' => 5,
    ],

    // Leaders of a group are shown anyone who has been refused a post for posting too often at least this many times in this
    // many days in that group. Each refusal counts once, however many times the person tries while they wait.
    'flag' => ['hits' => 3, 'days' => 7],

    // Contact details in the posts of new accounts.
    'contact' => [
        // A person is covered while the account is younger than this many hours, or has fewer than this many posts kept.
        'new_account_hours' => 24,
        'new_account_posts' => 3,

        // Where the check applies. Each key is a kind of text (see App\Models\ContentHold::KINDS).
        'surfaces' => [
            'topic' => true, 'reply' => true, 'photo' => true, 'question' => true,
            'feedback' => true, 'request' => true, 'bio' => true, 'intro' => true,
        ],

        // Offensive words. A text from anyone but a reviewer that holds one of these words is held, like a contact detail.
        // One word or phrase each; a word that ends in * also matches what follows it. Slurs are left for an administrator to add.
        'language' => [
            'enabled' => true,
            'words' => [
                'fuck*', 'motherfuck*', 'shit*', 'bullshit*', 'bitch*', 'asshole*', 'dumbass', 'jackass', 'bastard*', 'cunt*',
                'slut*', 'whore*', 'wanker*', 'twat*', 'piss off', 'prick',
            ],
        ],

        // Web addresses of these hosts are not held, besides the site's own. One host a line, without a path.
        'allowed_hosts' => [],

        // The patterns. `pattern` is a regular expression without delimiters, matched without regard to capitals, on
        // text that has been tidied first (see ContactScreen). `must` and `must_not` are strings that the pattern must
        // and must not match; a pattern is saved only if it passes them.
        'rules' => [
            [
                'key' => 'email', 'label' => 'Email address', 'enabled' => true,
                'pattern' => '(?<![a-z0-9._%+\-])[a-z0-9._%+\-]+@[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.[a-z]{2,}',
                'must' => ['write to anna.lee@example.com today', 'bob+dogs@mail.example.org'],
                'must_not' => ['meet at the park at 5', 'a @ b', 'the cost is 5 @ 3 each'],
            ],
            [
                'key' => 'url', 'label' => 'Web address', 'enabled' => true,
                'pattern' => '(?:https?://|ftp://|www\.)\S+|(?<![a-z0-9.\-])[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.(?:com|net|org|info|biz|io|co|us|me|app|dev|xyz|ly|gl|link|to|cc|tv|ru|cn|top|club|online|site|shop|store|live|gg|tk|ml|ga|cf|gq|edu|gov|ws|vip|click|buzz|fun|page|space)\b(?:/\S*)?',
                'must' => ['see https://example.com/page', 'go to www.example.org', 'bit.ly/abc123', 'visit example.com now'],
                'must_not' => ['Bring a coat. Thanks everyone', 'e.g. a hat', 'Hello.Welcome back'],
            ],
            [
                'key' => 'phone', 'label' => 'Phone number', 'enabled' => true,
                'pattern' => '(?<![\d])(?:\+?1[\s.\-]?)?(?:\(\d{3}\)|\d{3})[\s.\-]?\d{3}[\s.\-]?\d{4}(?![\d])|\+\d{1,3}[\s.\-]?\(?\d{1,4}\)?(?:[\s.\-]?\d{2,4}){2,4}(?![\d])',
                'must' => ['call 760-555-1234', 'call (760) 555 1234', '+1 760 555 1234', '7605551234'],
                'must_not' => ['meet 5:30-7:00', 'on 12/26/2026', '2026-12-26', 'we are 12 people'],
            ],
            [
                'key' => 'phone_spaced', 'label' => 'Phone number written digit by digit', 'enabled' => true,
                'pattern' => '(?<![\d])(?:\d[\s.\-]){9,12}\d(?![\d])',
                'must' => ['7 6 0 5 5 5 1 2 3 4', '7.6.0.5.5.5.1.2.3.4'],
                'must_not' => ['1 2 3 4 5', 'room 12 at 5'],
            ],
            [
                'key' => 'off_platform', 'label' => 'Invitation to talk elsewhere (off at first)', 'enabled' => false,
                'pattern' => '\b(?:whats\s?app|telegram|signal app|wechat|snapchat|kik|dm me|text me|message me on)\b',
                'must' => ['message me on telegram', 'add me on whatsapp'],
                'must_not' => ['see you Saturday'],
            ],
        ],
    ],
];
