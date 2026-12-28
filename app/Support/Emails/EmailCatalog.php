<?php

namespace App\Support\Emails;

/**
 * What there is to know about each email the site can send: when it goes, to whom, its limits, and which samples show it.
 * The words themselves are in lang/en/emails.php. The Emails screen and the email guide (scripts/emails/ in the project
 * root) are both made from this list, and EmailCatalogTest fails for an email that is missing from it.
 *
 * `number` is permanent: a new email takes the next free number, wherever it stands in the list. Code names in
 * parentheses are left out on the screen (see words()); `trigger` is for the guide only.
 */
class EmailCatalog
{
    /** How an email is delivered, in a few words. */
    public const DELIVERY = [
        'now' => 'At once',
        'group-run' => 'Next group mail run (every 5 minutes)',
        'daily-0807' => 'Daily, 08:07 Pacific',
        'daily-0812' => 'Daily, 08:12 Pacific',
        'daily-0917' => 'Daily, 09:17 Pacific',
        'reminder' => 'Group mail run, queued hourly',
        'digest' => 'Group mail run, from 08:00 Pacific',
        'held-items' => 'At once, then at most hourly',
        'by-hand' => 'When an administrator starts it',
    ];

    /** What each {name} in an email's words stands for. */
    public const VALUES = [
        'administrator' => 'The name of the administrator who made the change',
        'artist' => 'The artist’s name',
        'category' => 'What the report is about',
        'choices' => 'The link to the person’s email choices. An email from a group always carries it.',
        'change' => 'What was done: new words, or the original words put back',
        'changed_at' => 'The day and time of the change',
        'code' => 'The sign-in code',
        'collections' => 'A paragraph naming the collections to work on, when there are any',
        'count_are' => 'How many items wait, as “One item is” or “3 items are”',
        'days' => 'How many days the link works',
        'email' => 'The new email address',
        'email_title' => 'Which email was changed',
        'event' => 'The event’s title, when the message is about an event',
        'expires' => 'The day the link stops working',
        'extra' => 'A further duty of an editor, when there is one',
        'group' => 'The group’s name',
        'hours' => 'How many hours the link works',
        'invitation' => 'A paragraph about the invitation, which depends on the roles given',
        'inviter' => 'The name of the person who invites',
        'items' => 'The list of what is new, by group',
        'items_are' => 'How many items wait, as “An item is” or “Items are”',
        'link' => 'The address the link goes to',
        'leaders_message' => 'What the group’s leaders wrote, when they wrote something',
        'message' => 'The group’s own message',
        'minutes' => 'How many minutes the code or link works',
        'name' => 'The name of the person who gets the email',
        'note' => 'The reviewer’s note, when there is one',
        'oldest' => 'A sentence about how long the oldest item has waited',
        'page' => 'The name of the page the person looks after',
        'person' => 'The name of the person who asked to join',
        'question' => 'The question that was asked, up to 200 characters',
        'reason' => 'The reason the leader gave, when there is one',
        'reply' => 'The organizers’ answer',
        'report_list' => 'A line for each report that waits',
        'reports' => 'How many reports wait, as “1 report” or “2 reports”',
        'show' => 'The title of the show',
        'subject' => 'The subject the leader wrote',
        'submissions' => 'How many wait, as “1 event submission” or “3 event submissions”',
        'submissions_are' => 'The same with “is” or “are”',
        'summary_link' => 'The address of the person’s summary settings',
        'things' => 'How many new things there are, as “one thing” or “3 things”',
        'title' => 'The title of the event or conversation',
        'urgent' => 'How many reports are urgent, when any are',
        'waited' => 'How long the oldest has waited',
        'when' => 'The event’s day and time',
        'where' => 'A line with the event’s place, when it has one',
    ];

    /** Emails of the Holiday Lights section, which nothing served may name while that section is off. */
    private const HOLIDAY = ['holiday-waiting'];

    /**
     * The emails to show, in their sections. An email of a section that is switched off is left out.
     *
     * @return list<array{title: string, intro: string, emails: list<array<string, mixed>>}>
     */
    public static function shown(): array
    {
        return array_map(fn (array $section) => [
            ...$section,
            'emails' => array_values(array_filter($section['emails'], fn (array $email) => self::isShown($email['key']))),
        ], self::sections());
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        foreach (self::shown() as $section) {
            foreach ($section['emails'] as $email) {
                if ($email['key'] === $key) {
                    return [...$email, 'section' => $section['title']];
                }
            }
        }

        return null;
    }

    /** A fact without the code names in it, for a reader who does not work with the code. */
    public static function words(string $fact): string
    {
        return preg_replace('/ \([^()]*`[^()]*\)/', '', $fact);
    }

    private static function isShown(string $key): bool
    {
        return ! in_array($key, self::HOLIDAY, true) || config('services.holiday_lights.enabled');
    }

    /** @return list<array{title: string, intro: string, emails: list<array<string, mixed>>}> every email, shown or not */
    public static function sections(): array
    {
        return [
            [
                'title' => 'Account and sign-in',
                'intro' => 'Mail about a person\'s own account. Sent at once.',
                'emails' => [
                    [
                        'key' => 'sign-in-code',
                        'number' => 'E01',
                        'title' => 'Sign-in code',
                        'samples' => [
                            'second-step-code' => 'The code',
                        ],
                        'occasion' => 'A person who needs the second sign-in step has entered the right password.',
                        'recipient' => 'The person signing in: administrators, editors, curators, and anyone who is owner, co-organizer or moderator of a group.',
                        'delivery' => 'now',
                        'limits' => 'The code and the button work for 10 minutes (`auth.second_step.code_minutes`), in the browser that asked. The button does the same as typing the code. Five wrong tries, then a new code is needed. A device is remembered for 30 days; a password change ends that. If the mail cannot be sent, no code is kept.',
                        'controls' => 'None.',
                        'trigger' => '`SecondStep::send` after the password is accepted on a device that is not remembered.',
                    ],
                    [
                        'key' => 'sign-in-link',
                        'number' => 'E51',
                        'title' => 'Sign-in link',
                        'samples' => [
                            'sign-in-link' => 'The link',
                        ],
                        'occasion' => 'A person chooses "Email me a sign-in link" on the sign-in page.',
                        'recipient' => 'The address typed, only if it has an account that can sign in. The page says the same either way.',
                        'delivery' => 'now',
                        'limits' => 'The link works once, within 15 minutes (`auth.sign_in_link_minutes`), in any browser. A change of password or address ends it. The same address can be sent a few links, then must wait.',
                        'controls' => 'None.',
                        'trigger' => '`SignInLink::send`, after the page has answered.',
                    ],
                    [
                        'key' => 'password-reset',
                        'number' => 'E02',
                        'title' => 'Password reset link',
                        'samples' => [
                            'password-reset' => 'The link',
                        ],
                        'occasion' => 'A person submits the forgot-password form.',
                        'recipient' => 'The address typed, only if an account has it. The page says the same thing either way ("A reset link will be sent if the account exists.").',
                        'delivery' => 'now',
                        'limits' => 'The link works for 60 minutes (`auth.passwords.users.expire`). One request per 60 seconds per account (`throttle`).',
                        'controls' => 'None.',
                        'trigger' => '`PasswordResetLinkController::store`, which calls the framework\'s `Password::sendResetLink`.',
                    ],
                    [
                        'key' => 'site-invitation',
                        'number' => 'E03',
                        'title' => 'Invitation to the site',
                        'samples' => [
                            'invitation-resident' => 'Resident',
                            'invitation-artist' => 'Artist',
                            'invitation-editor' => 'Editor',
                            'invitation-market_manager' => 'Market manager',
                            'invitation-organization_manager' => 'Organization manager',
                            'invitation-curator' => 'Curator (any other role)',
                            'invitation-several' => 'Several roles at once (editor and artist as the sample)',
                            'invitation-collections' => 'With collections to work on',
                        ],
                        'occasion' => 'An administrator invites a person on the Users page, or sends the invitation again.',
                        'recipient' => 'The invited person. Accounts exist only by invitation.',
                        'delivery' => 'now',
                        'limits' => 'The link sets a first password, can be used once, and expires after 7 days (`auth.passwords.invitations.expire` = 10080 minutes). The mail prints the expiry date. If sending fails, the administrator sees the reason.',
                        'controls' => 'None.',
                        'trigger' => '`Admin\\UserController::sendInvitation`.',
                    ],
                    [
                        'key' => 'confirm-new-address',
                        'number' => 'E04',
                        'title' => 'Confirm a new email address',
                        'samples' => [
                            'email-change-confirm' => 'The link',
                        ],
                        'occasion' => 'A signed-in person asks on their Settings page to use a different email address.',
                        'recipient' => 'The new address.',
                        'delivery' => 'now',
                        'limits' => 'The link is signed and works for 24 hours (`EmailChange::HOURS`). A person may ask several times, then must wait an hour.',
                        'controls' => 'None. The address changes only after the link is used.',
                        'trigger' => '`EmailChange::request`.',
                    ],
                    [
                        'key' => 'address-in-use',
                        'number' => 'E05',
                        'title' => 'The new address already has an account',
                        'samples' => [
                            'email-change-in-use' => 'The note',
                        ],
                        'occasion' => 'A signed-in person asks to use a different email address, and another account already uses it.',
                        'recipient' => 'That address. The person who asked sees the same screen either way, so the form does not reveal who has an account.',
                        'delivery' => 'now',
                        'limits' => 'A person may ask several times, then must wait an hour.',
                        'controls' => 'None.',
                        'trigger' => '`EmailChange::request`.',
                    ],
                    [
                        'key' => 'address-change-notice',
                        'number' => 'E06',
                        'title' => 'Notice of a requested address change',
                        'samples' => [
                            'email-change-requested' => 'The notice',
                        ],
                        'occasion' => 'A signed-in person asks to use a different email address, so the owner of the account hears about it.',
                        'recipient' => 'The account\'s current address (not the new one).',
                        'delivery' => 'now',
                        'limits' => 'A person may ask several times, then must wait an hour.',
                        'controls' => 'None. It tells the person how to cancel the change and to set a new password.',
                        'trigger' => '`EmailChange::request`.',
                    ],
                ],
            ],
            [
                'title' => 'Notices to administrators and reviewers',
                'intro' => 'Mail to the people who run the site.',
                'emails' => [
                    [
                        'key' => 'deletion-requested',
                        'number' => 'E07',
                        'title' => 'A person asked to delete their account',
                        'samples' => [
                            'account-deletion-requested' => 'The notice',
                        ],
                        'occasion' => 'A signed-in person asks for their account to be deleted (after typing their password).',
                        'recipient' => 'Every administrator with an email address. Administrators cannot ask for deletion themselves.',
                        'delivery' => 'now',
                        'limits' => 'Sent once per request. Asking again while a request stands sends nothing. If the mail fails, the Users page marks the request.',
                        'controls' => 'None.',
                        'trigger' => '`Settings\\ProfileController::askForDeletion`.',
                    ],
                    [
                        'key' => 'wording-changed',
                        'number' => 'E52',
                        'title' => 'The words of a protected email were changed',
                        'samples' => [
                            'wording-changed' => 'The notice',
                        ],
                        'occasion' => 'An administrator publishes new words for an email that carries a code or a personal link, or that is about the safety of an account, or puts its original words back. The same goes for a phrase in such an email.',
                        'recipient' => 'Every other administrator with an email address. When there is no other, the one who made the change.',
                        'delivery' => 'now',
                        'limits' => 'One for each change. If it cannot be sent, the change stands and the screen says that nobody was told.',
                        'controls' => 'None. Its own words cannot be changed.',
                        'trigger' => '`Admin\\EmailWordingController`, `tell`.',
                    ],
                    [
                        'key' => 'submissions-waiting',
                        'number' => 'E08',
                        'title' => 'Event submissions waiting for review',
                        'samples' => [
                            'submissions-digest' => 'The daily mail (sample: 3 waiting, oldest 2 days)',
                        ],
                        'occasion' => 'Public event submissions are waiting for review.',
                        'recipient' => 'Every administrator who has not turned it off.',
                        'delivery' => 'daily-0807',
                        'limits' => 'Nothing is sent on a day with none waiting. The subject carries the count.',
                        'controls' => 'Each person can turn it off under Settings, as long as somebody still gets it. If nobody is left who wants it, it goes to everyone who could.',
                        'trigger' => '`submissions:notify-pending`.',
                    ],
                    [
                        'key' => 'holiday-waiting',
                        'number' => 'E09',
                        'title' => 'Holiday Lights submission waiting',
                        'samples' => [
                            'holiday-new' => 'A new submission',
                            'holiday-change' => 'A request to change or remove a listing',
                        ],
                        'occasion' => 'Someone sends a Holiday Lights listing, or asks to change or remove one.',
                        'recipient' => 'Every administrator who has not turned it off.',
                        'delivery' => 'now',
                        'limits' => 'A new submission sends nothing while another new one is already waiting, so one mail stands for a batch. A change request always sends.',
                        'controls' => 'Each person can turn it off under Settings, as long as somebody still gets it. If nobody is left who wants it, it goes to everyone who could.',
                        'trigger' => '`HolidayMail::received`.',
                    ],
                    [
                        'key' => 'art-waiting',
                        'number' => 'E10',
                        'title' => 'Artist page changes waiting for review',
                        'samples' => [
                            'art-waiting' => 'The notice',
                        ],
                        'occasion' => 'An artist sends changes, photos or a show for their artist page.',
                        'recipient' => 'People with the art-management permission who have not turned it off, except the sender.',
                        'delivery' => 'now',
                        'limits' => 'No second mail while something from the same artist is still waiting.',
                        'controls' => 'Each person can turn it off under Settings, as long as somebody still gets it. If nobody is left who wants it, it goes to everyone who could.',
                        'trigger' => '`ArtMail::tellReviewers`.',
                    ],
                    [
                        'key' => 'art-reviewed',
                        'number' => 'E11',
                        'title' => 'Result of a review of an artist\'s page',
                        'samples' => [
                            'art-reviewed-published' => 'Changes published',
                            'art-reviewed-declined' => 'Changes not published',
                            'art-reviewed-declined-note' => 'Changes not published, with a note from the reviewer',
                            'art-reviewed-photos' => 'Photos looked at',
                            'art-show-published' => 'Show published',
                            'art-show-declined' => 'Show not published, with a note',
                        ],
                        'occasion' => 'A reviewer publishes or declines what an artist sent.',
                        'recipient' => 'The artist. Nothing is sent when the artist reviews their own work.',
                        'delivery' => 'now',
                        'limits' => 'The photos mail goes only when none of the artist\'s photos is still in review. The reviewer\'s note, if any, is added as a "Note:" line.',
                        'controls' => 'None.',
                        'trigger' => '`ArtMail::tellArtist` and `ArtMail::photoReviewed`.',
                    ],
                    [
                        'key' => 'report-received',
                        'number' => 'E12',
                        'title' => 'A report was made in Groups',
                        'samples' => [
                            'report-received' => 'Ordinary report',
                            'report-received-urgent' => 'Urgent report',
                        ],
                        'occasion' => 'A member or visitor reports a group, a topic, an event or a person.',
                        'recipient' => 'Every administrator with an email address.',
                        'delivery' => 'now',
                        'limits' => 'Reports from visitors who are not signed in stop sending mail after 10 in an hour. They are still stored and appear in the daily list.',
                        'controls' => 'None.',
                        'trigger' => '`Groups\\Reports` (each kind of report ends in its private `file` method).',
                    ],
                    [
                        'key' => 'appeal-received',
                        'number' => 'E13',
                        'title' => 'An appeal was made in Groups',
                        'samples' => [
                            'appeal-received' => 'The notice',
                        ],
                        'occasion' => 'A person appeals against a moderation decision.',
                        'recipient' => 'Every administrator with an email address.',
                        'delivery' => 'now',
                        'limits' => 'None. The mail names the group only.',
                        'controls' => 'None.',
                        'trigger' => '`Groups\\Appeals::file`.',
                    ],
                    [
                        'key' => 'reports-daily',
                        'number' => 'E14',
                        'title' => 'Reports waiting in Groups (daily list)',
                        'samples' => [
                            'reports-digest' => 'The daily list (sample: 2 reports, 1 urgent)',
                        ],
                        'occasion' => 'At least one report is waiting.',
                        'recipient' => 'Every administrator who has not turned it off.',
                        'delivery' => 'daily-0812',
                        'limits' => 'Nothing is sent when no report is waiting. The list holds up to 20 reports, urgent first.',
                        'controls' => 'Each person can turn it off under Settings, as long as somebody still gets it. If nobody is left who wants it, it goes to everyone who could.',
                        'trigger' => '`groups:notify-open-reports`.',
                    ],
                ],
            ],
            [
                'title' => 'Groups: joining',
                'intro' => 'Invitations, requests to join, and the welcome.',
                'emails' => [
                    [
                        'key' => 'group-invitation',
                        'number' => 'E15',
                        'title' => 'Invitation to a group, by email',
                        'samples' => [
                            'group-invitation' => 'The invitation',
                            'group-invitation-reminder' => 'The one reminder',
                        ],
                        'occasion' => 'A leader invites an email address to a group.',
                        'recipient' => 'The address the leader typed. The person need not have an account.',
                        'delivery' => 'now',
                        'limits' => 'The link can be used once and expires after 7 days (`Invitations::EMAIL_DAYS`). A group may send 100 invitations a day. One reminder goes out 3 days later (daily job, 09:17 Pacific) when the group has follow-ups on, the invitation is unused, and the issuer may still invite; the reminder\'s link replaces the first. If sending fails, the invitation is not kept.',
                        'controls' => 'The reminder is a setting of each group (`invite_followups`).',
                        'trigger' => '`Groups\\Invitations::email`.',
                    ],
                    [
                        'key' => 'group-signup-confirm',
                        'number' => 'E16',
                        'title' => 'Confirm an address to join through an invitation link',
                        'samples' => [
                            'group-signup-confirm' => 'The link',
                        ],
                        'occasion' => 'A person opens a group\'s invitation link, has no account, and types an email address.',
                        'recipient' => 'The address typed. No account is made until the link is used.',
                        'delivery' => 'now',
                        'limits' => 'The link works for 48 hours (`GroupSignup::HOURS`).',
                        'controls' => 'None.',
                        'trigger' => '`Groups\\JoinController`.',
                    ],
                    [
                        'key' => 'group-account-exists',
                        'number' => 'E17',
                        'title' => 'That address already has an account',
                        'samples' => [
                            'group-account-exists' => 'The note',
                        ],
                        'occasion' => 'A person opens a group\'s invitation link and types an email address that already has an account.',
                        'recipient' => 'The address typed.',
                        'delivery' => 'now',
                        'limits' => 'None.',
                        'controls' => 'None.',
                        'trigger' => '`Groups\\JoinController`.',
                    ],
                    [
                        'key' => 'application-received',
                        'number' => 'E18',
                        'title' => 'A request to join, to the leaders',
                        'samples' => [
                            'application-received' => 'The notice',
                        ],
                        'occasion' => 'Someone asks to join a group that takes requests.',
                        'recipient' => 'The group\'s active leaders (owner and co-organizers). Moderators are not mailed.',
                        'delivery' => 'group-run',
                        'limits' => 'Each leader chooses: every request (the default), only the first of a waiting batch, or none. The mail names the person and never contains their answers. If the request has been decided before the run, the mail is dropped.',
                        'controls' => 'The leader\'s own choice on the join requests screen.',
                        'trigger' => '`GroupNotices::queueApplicationReceived`.',
                    ],
                    [
                        'key' => 'application-approved',
                        'number' => 'E19',
                        'title' => 'Your request to join was approved',
                        'samples' => [
                            'application-approved' => 'The mail',
                        ],
                        'occasion' => 'A leader approves a request, one at a time or in bulk.',
                        'recipient' => 'The person who asked.',
                        'delivery' => 'group-run',
                        'limits' => 'None beyond the group mail limits.',
                        'controls' => 'The "Choose which emails you get" link in the mail.',
                        'trigger' => '`GroupNotices::queueApplicationDecided`.',
                    ],
                    [
                        'key' => 'application-declined',
                        'number' => 'E20',
                        'title' => 'Your request to join was not approved',
                        'samples' => [
                            'application-declined' => 'Without a message',
                            'application-declined-message' => 'With the leaders\' message (up to 300 characters)',
                        ],
                        'occasion' => 'A leader declines a request, one at a time or in bulk, with or without a message.',
                        'recipient' => 'The person who asked. The mail does not name a leader.',
                        'delivery' => 'group-run',
                        'limits' => 'None beyond the group mail limits.',
                        'controls' => 'A "Stop email from groups" link, since the person is not a member.',
                        'trigger' => '`GroupNotices::queueApplicationDecided`.',
                    ],
                    [
                        'key' => 'group-welcome',
                        'number' => 'E21',
                        'title' => 'Welcome from the group',
                        'samples' => [
                            'group-welcome' => 'The welcome (the group\'s own text in the middle)',
                        ],
                        'occasion' => 'A person joins a group that has a welcome message.',
                        'recipient' => 'The new member.',
                        'delivery' => 'group-run',
                        'limits' => 'Dropped if it is still unsent after 7 days. The subject and body are the group\'s own words; only the frame is ours.',
                        'controls' => 'The member\'s announcement switch for the group.',
                        'trigger' => '`GroupNotices::queueWelcome`.',
                    ],
                ],
            ],
            [
                'title' => 'Groups: events',
                'intro' => 'Mail about an event of a group. All of it goes through the group mail run. The date and place shown are the event\'s time and its place name; a street address or online link is never in the mail.',
                'emails' => [
                    [
                        'key' => 'event-new',
                        'number' => 'E22',
                        'title' => 'New event',
                        'samples' => [
                            'event-new_event' => 'The mail',
                        ],
                        'occasion' => 'A group publishes an event (once for a repeating event).',
                        'recipient' => 'Members who have new-event email on, except the person who published it and anyone who has already answered any date of the event. Not sent for an invite-only event.',
                        'delivery' => 'group-run',
                        'limits' => 'A person who chose the daily summary gets it there instead.',
                        'controls' => 'Per group: all, changes only, or none; plus a new-event switch. An administrator can switch this email off for the whole site.',
                        'trigger' => '`GroupNotices::announceNew`.',
                    ],
                    [
                        'key' => 'event-confirmed',
                        'number' => 'E23',
                        'title' => 'You are going',
                        'samples' => [
                            'event-confirmed' => 'The mail',
                        ],
                        'occasion' => 'A person answers Going and has a place, or their request is approved.',
                        'recipient' => 'That person.',
                        'delivery' => 'group-run',
                        'limits' => 'Dropped if the person\'s answer has changed by the time of the run.',
                        'controls' => 'Per group: all (this mail is not sent to "changes only" or "none"). An administrator can switch this email off for the whole site. The email to someone whose request was approved is sent in any case.',
                        'trigger' => '`EventResponses`.',
                    ],
                    [
                        'key' => 'event-offered',
                        'number' => 'E24',
                        'title' => 'A place is held for you',
                        'samples' => [
                            'event-offered' => 'The mail',
                        ],
                        'occasion' => 'A place opens at a full event and the group holds it for the next person on the waitlist for a limited time.',
                        'recipient' => 'The person at the front of the waitlist.',
                        'delivery' => 'group-run',
                        'limits' => 'The time the place is held is shown on the event page, not in the mail.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`EventResponses`.',
                    ],
                    [
                        'key' => 'event-offer-lapsed',
                        'number' => 'E25',
                        'title' => 'The held place was not taken',
                        'samples' => [
                            'event-offer_lapsed' => 'The mail',
                        ],
                        'occasion' => 'The held place was not taken in time.',
                        'recipient' => 'The person it was held for.',
                        'delivery' => 'group-run',
                        'limits' => 'None.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`EventResponses::expireOffers`, every 10 minutes.',
                    ],
                    [
                        'key' => 'event-moved-up',
                        'number' => 'E26',
                        'title' => 'A place opened and you are going',
                        'samples' => [
                            'event-moved_up' => 'The mail',
                        ],
                        'occasion' => 'A place opens and the group moves the next waitlisted person up without a hold.',
                        'recipient' => 'The person moved up.',
                        'delivery' => 'group-run',
                        'limits' => 'None.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`EventResponses`.',
                    ],
                    [
                        'key' => 'event-changed',
                        'number' => 'E27',
                        'title' => 'The time or place changed',
                        'samples' => [
                            'event-changed' => 'The mail',
                        ],
                        'occasion' => 'A leader changes the time or place of an event.',
                        'recipient' => 'People who answered Going, Waitlisted or Interested, and people whose request is waiting. Not the person who made the change.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in a person\'s quiet hours when the event starts within 12 hours.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`GroupEvents`, through `GroupNotices::queueForAnswered`.',
                    ],
                    [
                        'key' => 'event-waiver-changed',
                        'number' => 'E50',
                        'title' => 'The waiver changed',
                        'samples' => [
                            'event-waiver_changed' => 'The mail',
                        ],
                        'occasion' => 'A leader changes the waiver of an event, or of several dates of a repeating event.',
                        'recipient' => 'People who answered Going or are on the waitlist and have not accepted the waiver as it reads now. Not the person who made the change.',
                        'delivery' => 'group-run',
                        'limits' => 'For several dates changed together, each person hears once, about the first date they answered.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`GroupNotices::queueWaiverChanged` and `queueWaiverChangedSeries`.',
                    ],
                    [
                        'key' => 'event-cancelled',
                        'number' => 'E28',
                        'title' => 'Event cancelled',
                        'samples' => [
                            'event-cancelled' => 'To a member',
                            'event-cancelled-outsider' => 'To someone who is not a member (answered a public event)',
                            'event-cancelled-reason' => 'To a member, with the reason the leader gave',
                        ],
                        'occasion' => 'A leader cancels an event.',
                        'recipient' => 'People who answered Going, Waitlisted or Interested, and people whose request is waiting, including people outside the group who answered a public event. Not the person who cancelled it.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the event starts within 12 hours.',
                        'controls' => 'The one mail that reaches a member who chose "none" for the group. Only the switch for all group email stops it. People outside the group get a "Stop email from groups" link.',
                        'trigger' => '`GroupEventController`, through `GroupNotices::queueForAnswered`.',
                    ],
                    [
                        'key' => 'event-postponed',
                        'number' => 'E29',
                        'title' => 'Event postponed',
                        'samples' => [
                            'event-postponed' => 'The mail',
                        ],
                        'occasion' => 'A leader puts an event off without a new date.',
                        'recipient' => 'People who answered Going, Waitlisted or Interested, and people whose request is waiting.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the event starts within 12 hours.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`GroupEventController`.',
                    ],
                    [
                        'key' => 'event-rescheduled',
                        'number' => 'E30',
                        'title' => 'A new date for the event',
                        'samples' => [
                            'event-rescheduled' => 'The mail',
                        ],
                        'occasion' => 'A postponed event is given a date.',
                        'recipient' => 'People who answered Going, Waitlisted or Interested, and people whose request is waiting. News of the postponement that has not gone out is dropped.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the event starts within 12 hours.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`GroupNotices::rescheduled`.',
                    ],
                    [
                        'key' => 'event-restored',
                        'number' => 'E31',
                        'title' => 'Event is back on',
                        'samples' => [
                            'event-restored' => 'The mail',
                        ],
                        'occasion' => 'A cancelled event is put back.',
                        'recipient' => 'People who answered Going, Waitlisted or Interested, and people whose request is waiting. If it is put back before anyone was told of the cancellation, nothing is sent.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the event starts within 12 hours.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`GroupNotices::restored`.',
                    ],
                    [
                        'key' => 'event-reminder',
                        'number' => 'E32',
                        'title' => 'Reminder the day before',
                        'samples' => [
                            'event-reminder' => 'The mail',
                        ],
                        'occasion' => 'An event is within 24 hours.',
                        'recipient' => 'People who answered Going at least 24 hours before the start. Someone who answered later is not reminded.',
                        'delivery' => 'reminder',
                        'limits' => 'One per event start time. If the start time changes, the earlier reminder no longer applies.',
                        'controls' => 'Per group: all only. An administrator can switch this email off for the whole site.',
                        'trigger' => '`GroupNotices::queueReminders`.',
                    ],
                    [
                        'key' => 'event-changed-series',
                        'number' => 'E33',
                        'title' => 'A repeating event changed, this date and later',
                        'samples' => [
                            'event-changed_series' => 'The mail',
                        ],
                        'occasion' => 'A leader changes the time or place of a repeating event from one date on.',
                        'recipient' => 'People who answered any of those dates. Each person hears once, about the first date they answered.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the first date starts within 12 hours.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`RepeatingEvents`, through `GroupNotices::queueForSeries`.',
                    ],
                    [
                        'key' => 'event-cancelled-series',
                        'number' => 'E34',
                        'title' => 'A repeating event cancelled, this date and later',
                        'samples' => [
                            'event-cancelled_series' => 'The mail',
                        ],
                        'occasion' => 'A leader cancels a repeating event from one date on.',
                        'recipient' => 'People who answered any of those dates. Each person hears once, about the first date they answered.',
                        'delivery' => 'group-run',
                        'limits' => 'May go out in quiet hours when the first date starts within 12 hours.',
                        'controls' => 'Reaches a member who chose "none" for the group. Only the switch for all group email stops it.',
                        'trigger' => '`RepeatingEvents`.',
                    ],
                    [
                        'key' => 'event-host-asked',
                        'number' => 'E35',
                        'title' => 'Will you host?',
                        'samples' => [
                            'event-host_asked' => 'The mail',
                        ],
                        'occasion' => 'A leader asks a member to host an event, even a draft.',
                        'recipient' => 'The member asked.',
                        'delivery' => 'group-run',
                        'limits' => 'Only while the invitation to host is still open.',
                        'controls' => 'Only the switch for all group email stops it.',
                        'trigger' => '`EventHosts`, through `GroupNotices::queueInvitation`.',
                    ],
                    [
                        'key' => 'event-invited',
                        'number' => 'E36',
                        'title' => 'You are invited to an event',
                        'samples' => [
                            'event-invited' => 'The mail',
                        ],
                        'occasion' => 'A leader invites a member to an event.',
                        'recipient' => 'The member invited.',
                        'delivery' => 'group-run',
                        'limits' => 'Not sent if the member chose "none" for the group.',
                        'controls' => 'Sent at "all" and "changes only". "None" for the group stops it, and so does the switch for all group email.',
                        'trigger' => '`EventInvites`, through `GroupNotices::queueInvited`.',
                    ],
                    [
                        'key' => 'event-asks-to-come',
                        'number' => 'E37',
                        'title' => 'Someone asked to come (waiting for approval)',
                        'samples' => [
                            'event-asks_to_come' => 'The mail',
                        ],
                        'occasion' => 'A person asks to come to an event that needs approval.',
                        'recipient' => 'Whoever runs the event: its hosts, or whoever scheduled it.',
                        'delivery' => 'group-run',
                        'limits' => 'Only while someone is still waiting and the recipient can still answer them. The mail does not name the person.',
                        'controls' => 'Per group choice of the recipient.',
                        'trigger' => '`GroupNotices::queueRequest`.',
                    ],
                    [
                        'key' => 'event-approved-waiting',
                        'number' => 'E38',
                        'title' => 'Approved, on the waitlist',
                        'samples' => [
                            'event-approved_waiting' => 'The mail',
                        ],
                        'occasion' => 'A request to come is approved while the event is full.',
                        'recipient' => 'The person who asked.',
                        'delivery' => 'group-run',
                        'limits' => 'Dropped if the person\'s answer has changed.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`EventResponses`.',
                    ],
                    [
                        'key' => 'event-not-approved',
                        'number' => 'E39',
                        'title' => 'Request to come was not approved',
                        'samples' => [
                            'event-not_approved' => 'The mail',
                        ],
                        'occasion' => 'A request to come to an event is declined.',
                        'recipient' => 'The person who asked.',
                        'delivery' => 'group-run',
                        'limits' => 'Dropped if the person\'s answer has changed.',
                        'controls' => 'Sent at "changes only" as well.',
                        'trigger' => '`EventResponses`.',
                    ],
                    [
                        'key' => 'event-members-only',
                        'number' => 'E40',
                        'title' => 'The event is now for members only',
                        'samples' => [
                            'event-members_only' => 'The mail',
                        ],
                        'occasion' => 'A public event is changed to members only.',
                        'recipient' => 'People who are not members and had answered the event; their answers are removed.',
                        'delivery' => 'group-run',
                        'limits' => 'The one mail that goes after an event stops being public.',
                        'controls' => 'A "Stop email from groups" link.',
                        'trigger' => '`Outsiders`, through `GroupNotices::queue`.',
                    ],
                ],
            ],
            [
                'title' => 'Groups: conversations, announcements and the summary',
                'intro' => 'Mail from a group\'s conversations and its leaders.',
                'emails' => [
                    [
                        'key' => 'conversation-new-topic',
                        'number' => 'E41',
                        'title' => 'Someone started a conversation',
                        'samples' => [
                            'conversation-new_topic' => 'The mail',
                        ],
                        'occasion' => 'A person starts a conversation in a group or under an event.',
                        'recipient' => 'Whoever runs that place: the hosts of the event (or whoever scheduled it), otherwise the group\'s owner and co-organizers. Not the author.',
                        'delivery' => 'group-run',
                        'limits' => 'One mail per conversation and person. Dropped at send time if the person has opened the conversation since, is no longer one of those who run it, or the conversation is held or removed.',
                        'controls' => 'The member\'s "conversation email" switch for the group, the summary choice, and the switch for all group email. An administrator can switch this email off for the whole site.',
                        'trigger' => '`GroupNotices::queueNewTopic`.',
                    ],
                    [
                        'key' => 'conversation-for-everyone',
                        'number' => 'E42',
                        'title' => 'A leader wrote to everyone in a conversation',
                        'samples' => [
                            'conversation-mention' => 'The mail',
                        ],
                        'occasion' => 'A leader writes to everyone in a conversation.',
                        'recipient' => 'Every other active member, except people blocked either way with the writer. Not sent to someone who has opened the topic since.',
                        'delivery' => 'group-run',
                        'limits' => 'One mail per conversation and person. Dropped at send time if the person has opened the conversation since.',
                        'controls' => 'The member\'s "conversation email" switch for the group, the summary choice, and the switch for all group email.',
                        'trigger' => '`GroupNotices::queueMention`.',
                    ],
                    [
                        'key' => 'conversation-reply',
                        'number' => 'E43',
                        'title' => 'New reply in a conversation',
                        'samples' => [
                            'conversation-reply' => 'The mail',
                        ],
                        'occasion' => 'Someone replies in a conversation.',
                        'recipient' => 'The person who started it and everyone who replied, except the replier and people blocked either way.',
                        'delivery' => 'group-run',
                        'limits' => 'One mail stands for all later replies until the person opens the conversation again. Dropped at send time if there is nothing unread from someone else.',
                        'controls' => 'The member\'s "conversation email" switch for the group, the summary choice, and the switch for all group email. An administrator can switch this email off for the whole site.',
                        'trigger' => '`GroupNotices::queueReply`.',
                    ],
                    [
                        'key' => 'announcement',
                        'number' => 'E44',
                        'title' => 'Announcement or message from a group\'s leaders',
                        'samples' => [
                            'announcement' => 'An announcement to the group',
                            'announcement-event' => 'A message about an event',
                        ],
                        'occasion' => 'A leader sends an announcement, optionally scheduled for a later time, or a message about an event.',
                        'recipient' => 'The audience the leader chose.',
                        'delivery' => 'group-run',
                        'limits' => 'An announcement still unsent after 7 days is dropped. The subject and body are the leader\'s own words; only the frame is ours.',
                        'controls' => 'Announcements have their own switch per group. Messages about an event follow the group choice and are sent at "changes only".',
                        'trigger' => '`GroupMessages`, through `GroupNotices::queueMessage`.',
                    ],
                    [
                        'key' => 'group-summary',
                        'number' => 'E45',
                        'title' => 'Summary of what is new in your groups',
                        'samples' => [
                            'digest' => 'The summary',
                        ],
                        'occasion' => 'A person chose the summary in their settings.',
                        'recipient' => 'That person, instead of single mails for new events, new conversations, replies, announcements and "for everyone" posts. Mail that changes their own plans still comes alone.',
                        'delivery' => 'digest',
                        'limits' => 'One mail per person per run; it lists the items since the last summary.',
                        'controls' => 'The person\'s settings page.',
                        'trigger' => '`GroupNotices::sendDigests`.',
                    ],
                ],
            ],
            [
                'title' => 'Groups: questions',
                'intro' => 'A question from someone who is not a member, and the answer.',
                'emails' => [
                    [
                        'key' => 'question-received',
                        'number' => 'E46',
                        'title' => 'A question for the group',
                        'samples' => [
                            'question-received' => 'The notice',
                        ],
                        'occasion' => 'A person who is not a member sends a group a question (from the group or an event page).',
                        'recipient' => 'The group\'s leaders, except suspended accounts and people who turned off group email.',
                        'delivery' => 'now',
                        'limits' => 'A person may send 3 questions to one group in a day. A mail service that is down does not lose the question.',
                        'controls' => 'The leader\'s switch for all group email.',
                        'trigger' => '`Groups\\Questions::ask`.',
                    ],
                    [
                        'key' => 'question-answered',
                        'number' => 'E47',
                        'title' => 'The group answered your question',
                        'samples' => [
                            'question-answered' => 'The mail',
                        ],
                        'occasion' => 'A leader answers the question on the site.',
                        'recipient' => 'The person who asked.',
                        'delivery' => 'now',
                        'limits' => 'The question is quoted up to 200 characters.',
                        'controls' => 'None.',
                        'trigger' => '`Groups\\Questions::answer`.',
                    ],
                ],
            ],
            [
                'title' => 'Safety: held posts',
                'intro' => 'Mail to the people who review held posts. It gives a count and a link and never the text.',
                'emails' => [
                    [
                        'key' => 'held-items',
                        'number' => 'E48',
                        'title' => 'Items are waiting for review',
                        'samples' => [
                            'held-items-one' => 'One item waiting',
                            'held-items-many' => 'Several waiting (sample: 3, oldest about 5 hours)',
                        ],
                        'occasion' => 'A new account\'s text with a contact detail is held (a topic, reply, photo caption, question, feedback, request to join or an introduction), and while items still wait.',
                        'recipient' => 'Every administrator, and anyone given the permission to review held posts, who has not turned it off.',
                        'delivery' => 'held-items',
                        'limits' => 'One mail when the first item is held, then at most one an hour while any wait, then a reminder after a day. It gives a count and how long the oldest has waited. It never carries what was written, who wrote it or the group.',
                        'controls' => 'Each person can turn it off under Settings, as long as somebody still gets it. If nobody is left who wants it, it goes to everyone who could.',
                        'trigger' => '`Safety\\ContentHolds::tellReviewers`, called when an item is held and by the hourly job.',
                    ],
                ],
            ],
            [
                'title' => 'Page owners: keeping details current',
                'intro' => 'Mail to the people who look after a page of the site. Sent only when an administrator starts it; nothing is scheduled.',
                'emails' => [
                    [
                        'key' => 'confirm-details',
                        'number' => 'E49',
                        'title' => 'Are the details still current?',
                        'samples' => [
                            'confirm-details' => 'The reminder (sample: a farmers market)',
                        ],
                        'occasion' => 'A farmers market that is not hidden was last checked more than 90 days ago, or never, and an administrator sends the reminders. Or an administrator asks one manager from the market\'s staff screen, whenever the last check was. Only farmers markets have this today.',
                        'recipient' => 'Each person with an active assignment as manager of that market, who has an email address and is not suspended. One mail for each person and market.',
                        'delivery' => 'by-hand',
                        'limits' => 'The same person is not asked about the same page again within 30 days (`details.repeat_days`), unless an administrator chooses **Send again** on the market\'s staff screen. At most 20 a run (`details.per_run`). The link in the button signs the person in and works for 3 days (`details.link_days`); it can be used again within that time.',
                        'controls' => 'None. There is no person-level switch and no unsubscribe link.',
                        'trigger' => '`Details\\Reminders::send`, from the **Ask** button on a market\'s staff screen or from `php artisan details:remind --send`. Without `--send` the command only lists who would be asked.',
                    ],
                ],
            ],
        ];
    }
}
