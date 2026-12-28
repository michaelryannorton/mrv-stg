<?php

/*
| The words of each email the site sends. App\Support\Emails\EmailWording reads them; the notification classes supply the
| values for the {names}. EmailBaselineTest compares each email with its recorded wording, so a change here is also a
| change to that record.
|
| templates: subject, greeting (left out: the shared one), above and below (the text above and below the button; a blank
| line starts a new paragraph; Markdown), button, sign_off (left out: the shared one). Messages from a group have intro,
| heading and body in place of greeting and above, and are not read as Markdown.
| phrases: pieces that several emails share, or that depend on a count or a choice.
*/

$event = fn (string $subject, string $intro) => [
    'subject' => $subject,
    'above' => "{$intro}\n\n{reason}\n\n> **{title}**\n>\n> When: {when} (Pacific time)\n>\n> {where}",
    'button' => 'See the event',
    'below' => '{choices}',
];
$conversation = fn (string $subject, string $intro) => [
    'subject' => $subject,
    'above' => "{$intro}\n\n{title}",
    'button' => 'Read it',
    'below' => '{choices}',
];
$note = fn (string $subject, string $intro, string $heading, string $body) => [
    'subject' => $subject,
    'intro' => $intro,
    'heading' => $heading,
    'body' => $body,
    'button' => 'See it on the site',
    'below' => 'Replies to this email do not reach the group.',
];

return [
    'layout' => [
        'button_help' => 'If the button does not work, copy this address into your browser:',
    ],

    'phrases' => [
        'greeting' => 'Hello,',
        'sign_off' => 'Mojave River Valley',

        'choices' => '[Choose which emails you get from {group}]({link})',
        'choices_outsider' => '[Stop email from groups]({link})',
        'note_choices' => 'Choose which emails you get from {group}',
        'note_choices_outsider' => 'Stop email from groups',

        'event_reason' => 'Reason given: {reason}',
        'event_where' => 'Where: {place}',
        'leaders_message' => 'Message from the group’s leaders: {message}',
        'reviewer_note' => 'Note: {note}',

        'digest_things' => ['one' => 'one thing', 'many' => '{count} things'],
        'digest_group' => '**{group}**',
        'digest_item' => '- {kind}: [{title}]({link})',
        'digest_kind' => [
            'new_event' => 'New event',
            'new_topic' => 'New conversation',
            'mention' => 'For everyone, in',
            'reply' => 'New reply in',
            'announcement' => 'Announcement',
        ],

        'submissions' => ['one' => '1 event submission', 'many' => '{count} event submissions'],
        'submissions_are' => ['one' => '1 event submission is', 'many' => '{count} event submissions are'],
        'reports' => ['one' => '1 report', 'many' => '{count} reports'],
        'reports_urgent' => '({count} urgent)',
        'held' => ['one' => 'An item is', 'many' => 'Items are'],
        'held_are' => ['one' => 'One item is', 'many' => '{count} items are'],
        'held_oldest' => [
            'new' => 'The oldest came in within the last hour.',
            'hour' => 'The oldest has waited about an hour.',
            'hours' => 'The oldest has waited about {hours} hours.',
        ],

        'invitation_collections' => 'You have also been asked to help with {collections}. After you sign in you will find it in the menu; you can edit records there and mark them Complete, and an administrator reviews them before visitors see them.',
        'invitation_holiday' => ', review Holiday Lights signups,',
        'invitation_role' => [
            'artist' => '{inviter} has invited you to look after your artist page on Mojave River Valley.',
            'editor' => '{inviter} has invited you to Mojave River Valley as an editor. You can edit pages, pictures and the art section{extra} and curate events for the channels assigned to you.',
            'market_manager' => '{inviter} has invited you to look after a farmers market\'s page on Mojave River Valley. After you set your password you can change what visitors read about your market.',
            'organization_manager' => '{inviter} has invited you to look after an organization\'s listings on Mojave River Valley. After you set your password you can keep its events and its profile up to date, and add events of your own.',
            'resident' => '{inviter} has invited you to Mojave River Valley. With an account you can see the community groups, answer their public events and ask their organizers a question. You need to be 18 or older.',
            'other' => '{inviter} has invited you to help curate community events as a {role}.',
        ],
        'invitation_roles' => '{inviter} has invited you to Mojave River Valley as {roles}.',
        'invitation_each' => [
            'artist' => 'As an artist you look after your artist page.',
            'market_manager' => 'As a market manager you look after the page of the farmers market assigned to you.',
            'organization_manager' => 'As an organization manager you keep the events and profile of the organization assigned to you up to date.',
            'editor' => 'As an editor you can edit pages, pictures and the art section{extra} and curate events for the channels assigned to you.',
            'other' => 'As a {role} you help curate events for the channels assigned to you.',
        ],
    ],

    'templates' => [
        // Account and sign-in
        'sign-in-code' => [
            'subject' => 'Your sign-in code for Mojave River Valley',
            'above' => "Your sign-in code is:\n\n**{code}**\n\nType it where you are signing in, or use the button in that same browser. Both work for {minutes} minutes.",
            'button' => 'Finish signing in',
            'below' => 'If you did not just sign in, someone has your password. Change it, and tell the site’s administrator.',
        ],
        'sign-in-link' => [
            'subject' => 'Your sign-in link for Mojave River Valley',
            'above' => 'Use the button to sign in to Mojave River Valley. You do not need your password.',
            'button' => 'Sign in',
            'below' => "The link works once, within {minutes} minutes.\n\nIf you did not ask for it, ignore this email. Do not forward it: anyone with the link can sign in as you.",
        ],
        'password-reset' => [
            'subject' => 'Reset your password',
            'above' => 'Someone asked to reset the password for your account on Mojave River Valley.',
            'button' => 'Choose a new password',
            'below' => "The link works for {minutes} minutes.\n\nIf that was not you, ignore this email. Your password stays as it is.",
        ],
        'site-invitation' => [
            'subject' => 'You are invited to Mojave River Valley',
            'greeting' => 'Hello {name},',
            'above' => "{invitation}\n\n{collections}",
            'button' => 'Set your password',
            'below' => "This link can be used once and expires on {expires}.\n\nIf you were not expecting this invitation, you can ignore this email.",
        ],
        'confirm-new-address' => [
            'subject' => 'Confirm your new email address',
            'above' => 'An account on Mojave River Valley asked to use this address.',
            'button' => 'Confirm this address',
            'below' => "Sign in with your current address if asked. The link works for {hours} hours.\n\nIf that was not you, ignore this email. Nothing changes without this step.",
        ],
        'address-in-use' => [
            'subject' => 'This address already has an account',
            'above' => 'This address was entered as a new address for an account on Mojave River Valley. It already has an account of its own, so nothing was changed.',
            'button' => 'Sign in',
        ],
        'address-change-notice' => [
            'subject' => 'A new email address was asked for',
            'above' => "Your account on Mojave River Valley asked to change its email address to {email}.\n\nIt changes only after that address is confirmed.\n\nIf you did not ask for this, sign in, cancel the change under Settings and set a new password.",
            'button' => 'Open settings',
        ],

        // Notices to administrators, reviewers and artists
        'deletion-requested' => [
            'subject' => 'A request to delete an account',
            'above' => 'A person asked for their account to be deleted. Open it to see who, and remove it there.',
            'button' => 'Open the account',
        ],
        // Not changeable on the Emails screen, and with a greeting and sign-off of its own, so that no change there reaches it.
        'wording-changed' => [
            'subject' => 'The words of a protected email were changed',
            'greeting' => 'Hello,',
            'above' => "An email that carries a code or a personal link, or that is about the safety of an account, has different words now.\n\n> **{email_title}**\n>\n> {change}\n>\n> By {administrator}, {changed_at} (Pacific time)",
            'button' => 'See the words',
            'below' => 'If you did not expect this, bring the earlier words back from the History on that screen, and make sure that {administrator} sets a new password.',
            'sign_off' => 'Mojave River Valley',
        ],
        'submissions-waiting' => [
            'subject' => '{submissions} waiting for review',
            'greeting' => 'Hello {name},',
            'above' => '{submissions_are} waiting for review. The oldest has been waiting {waited}.',
            'button' => 'Review submissions',
            'below' => 'This email is sent once a day, and only while at least one submission is pending.',
        ],
        'holiday-new' => [
            'subject' => 'A Holiday Lights submission is waiting for review',
            'greeting' => 'Hello {name},',
            'above' => 'A Holiday Lights submission is waiting for review.',
            'button' => 'Open the Holiday Lights review',
        ],
        'holiday-change' => [
            'subject' => 'Someone asked to change or remove a holiday listing',
            'greeting' => 'Hello {name},',
            'above' => 'Someone asked to change or remove a holiday listing.',
            'button' => 'Open the Holiday Lights review',
        ],
        'art-waiting' => [
            'subject' => 'Waiting for review: {artist}\'s artist page',
            'greeting' => 'Hello {name},',
            'above' => '{artist} has sent something for their artist page: changes, photos or a show. They do not show until someone approves them.',
            'button' => 'Look at what is waiting',
            'below' => 'You get no second email while something from this artist is still waiting.',
        ],
        'art-published' => [
            'subject' => 'Your artist page changes are published',
            'greeting' => 'Hello {name},',
            'above' => "The changes you sent for your artist page are now on it.\n\n{note}",
            'button' => 'Open my artist page',
        ],
        'art-declined' => [
            'subject' => 'Your artist page changes were not published',
            'greeting' => 'Hello {name},',
            'above' => "The changes you sent for your artist page were not published.\n\n{note}",
            'button' => 'Open my artist page',
        ],
        'art-photos' => [
            'subject' => 'We have looked at your photos',
            'greeting' => 'Hello {name},',
            'above' => "We have looked at all the photos you sent. Your artist page lists the ones we kept.\n\n{note}",
            'button' => 'Open my artist page',
        ],
        'art-show-published' => [
            'subject' => 'Your show is published',
            'greeting' => 'Hello {name},',
            'above' => "Your show \"{show}\" is now on your artist page.\n\n{note}",
            'button' => 'Open my artist page',
        ],
        'art-show-declined' => [
            'subject' => 'Your show was not published',
            'greeting' => 'Hello {name},',
            'above' => "What you sent for your show \"{show}\" was not published.\n\n{note}",
            'button' => 'Open my artist page',
        ],
        'report-received' => [
            'subject' => 'A new report in Groups',
            'above' => 'A report was made. Category: {category}. Group: {group}.',
            'button' => 'Open the report',
        ],
        'report-received-urgent' => [
            'subject' => 'URGENT: a report in Groups',
            'above' => 'An urgent report was made. Category: {category}. Group: {group}.',
            'button' => 'Open the report',
        ],
        'appeal-received' => [
            'subject' => 'An appeal in Groups',
            'above' => 'A person appealed against a decision. Group: {group}.',
            'button' => 'Open the appeals',
        ],
        'reports-daily' => [
            'subject' => '{reports} waiting in Groups {urgent}',
            'above' => '{report_list}',
            'button' => 'Open the report queue',
            'below' => 'This email is sent once a day, and only while a report is waiting.',
        ],
        'held-items' => [
            'subject' => '{items_are} waiting for review',
            'above' => "{count_are} waiting for review.\n\n{oldest}",
            'button' => 'Open the queue',
        ],
        'confirm-details' => [
            'subject' => 'Are the details for {page} still current?',
            'greeting' => 'Hello {name},',
            'above' => "You look after the page for {page} on Mojave River Valley. Visitors use it to plan a trip, so we ask now and then whether it is still right: hours, address, what is sold, how to reach you.\n\nThe button opens the page for it, where you can look over the details, tap **Confirm current** if they are right, or change them if they are not.",
            'button' => 'Review and confirm',
            'below' => 'The button signs you in and works for {days} days. You will not be asked about the same page more than once a month.',
        ],

        // Groups: joining
        'group-invitation' => [
            'subject' => 'You are invited to {group}',
            'above' => '{inviter} has invited you to join {group}, a group on Mojave River Valley.',
            'button' => 'See the invitation',
            'below' => "This invitation is for you, can be used once, and expires on {expires}.\n\nIf you were not expecting it, you can ignore this email.",
        ],
        'group-invitation-reminder' => [
            'subject' => 'A reminder: you are invited to {group}',
            'above' => '{inviter} invited you to join {group} a few days ago. This is the only reminder. The link below replaces the earlier one.',
            'button' => 'See the invitation',
            'below' => "This invitation is for you, can be used once, and expires on {expires}.\n\nIf you were not expecting it, you can ignore this email.",
        ],
        'group-signup-confirm' => [
            'subject' => 'Confirm your email address',
            'above' => 'This address was entered to join {group} on Mojave River Valley.',
            'button' => 'Confirm and join',
            'below' => "The link works for {hours} hours.\n\nIf that was not you, ignore this email. No account is created without this step.",
        ],
        'group-account-exists' => [
            'subject' => 'You already have an account',
            'above' => 'This address was entered to join {group}. It already has an account, so log in and then open the invitation.',
            'button' => 'Open the invitation',
            'below' => 'If that was not you, you can ignore this email.',
        ],
        'application-received' => $note('A request to join {group}', 'Someone has asked to join {group}.', '{person} asked to join', 'Open the group’s join requests on the site to read the request and decide. What they wrote is not in this email.'),
        'application-approved' => $note('{group} approved your request', 'You asked to join {group}.', 'Your request was approved', 'You are now a member of {group}.'),
        'application-declined' => $note('Your request to join {group}', 'You asked to join {group}.', 'Your request was not approved', "The group’s leaders did not approve your request.\n\n{leaders_message}"),
        'group-welcome' => $note('Welcome to {group}', 'You joined {group}. Its organizers wrote this for new members.', 'Welcome to {group}', '{message}'),

        // Groups: events
        'event-new_event' => $event('New event: {title}', '{group} has added an event.'),
        'event-confirmed' => $event('You are going: {title}', 'You are on the list for this event of {group}.'),
        'event-offered' => $event('A place is held for you: {title}', 'A place opened at this event of {group} and is held for you for a limited time. Open the event to take it. The time is shown there. If you do not take it in time, you come off the waitlist.'),
        'event-offer_lapsed' => $event('The place was not taken: {title}', 'The place held for you at this event of {group} was not taken in time, so you are no longer on the waitlist. Open the event and answer Going again if you still want to come. If it is full you join the back of the waitlist.'),
        'event-moved_up' => $event('A place opened: {title}', 'A place opened at this event of {group}. You have moved off the waitlist and are now going.'),
        'event-changed' => $event('Changed: {title}', '{group} has changed the time or place of an event you answered. These are the details now.'),
        'event-waiver_changed' => $event('The waiver changed: {title}', '{group} has changed the waiver for an event you are going to or waiting for. Open the event to read it and accept it. Until you do, the event shows that you have not.'),
        'event-cancelled' => $event('Cancelled: {title}', '{group} has cancelled this event.'),
        'event-postponed' => $event('Postponed: {title}', '{group} has put this event off. Your answer is kept, and you will hear when there is a new date.'),
        'event-rescheduled' => $event('New date: {title}', '{group} has a new date for this event. Open it to change your answer if it does not suit you.'),
        'event-restored' => $event('Back on: {title}', '{group} had cancelled this event and has put it back on.'),
        'event-reminder' => $event('Reminder: {title}', 'You are going to this event of {group}, and it is coming up.'),
        'event-changed_series' => $event('Changed: {title}, this and later dates', '{group} has changed the time or place of a repeating event you answered, from this date on. These are the details of the first of them.'),
        'event-cancelled_series' => $event('Cancelled: {title}, this and later dates', '{group} has cancelled a repeating event you answered, from this date on.'),
        'event-host_asked' => $event('Will you host: {title}', '{group} asks you to host this event. Open it to accept or decline.'),
        'event-invited' => $event('You are invited: {title}', '{group} invites you to this event. Open it to answer.'),
        'event-asks_to_come' => $event('Waiting for approval: {title}', 'Someone has asked to come to this event of {group}. Open it to approve them or not.'),
        'event-approved_waiting' => $event('Approved, on the waitlist: {title}', 'Your request for this event of {group} was approved. It is full, so you are on the waitlist.'),
        'event-not_approved' => $event('Not approved: {title}', 'Your request to come to this event of {group} was not approved.'),
        'event-members_only' => $event('Now for members only: {title}', '{group} has made this event one for its members only, so your answer to it has been removed.'),

        // Groups: conversations, announcements, the summary and questions
        'conversation-new_topic' => $conversation('New topic: {title}', 'Someone started a conversation in {group}.'),
        'conversation-mention' => $conversation('For everyone in the group: {title}', 'A leader of {group} wrote to everyone in a conversation.'),
        'conversation-reply' => $conversation('New reply: {title}', 'Someone replied in a conversation of {group} that you are part of.'),
        'announcement' => $note('{group}: {subject}', 'An announcement from {group}.', '{subject}', '{message}'),
        'announcement-event' => $note('{group}: {subject}', 'A message from {group} about its event “{event}”.', '{subject}', '{message}'),
        'group-summary' => [
            'subject' => 'Your groups: {things} new',
            'above' => "This is what is new in your groups since the last summary. What was written stays on the site.\n\n{items}\n\n{choices}\n\n[Change when you get a summary, or stop it]({summary_link})",
        ],
        'question-received' => [
            'subject' => 'A question for {group}',
            'above' => 'Someone who is not a member has sent {group} a question. Read it and answer it on the site.',
            'button' => 'See the question',
        ],
        'question-answered' => [
            'subject' => '{group} has answered your question',
            'above' => "The organizers of {group} wrote:\n\n{reply}\n\nYou asked: {question}",
        ],
    ],
];
