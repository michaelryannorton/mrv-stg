<?php

namespace App\Support\Emails;

use App\Models\User;
use App\Notifications as N;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Notification;

/**
 * Each email the site can send, made with sample data: for the Emails screen, for the email guide, and for the test that
 * compares every email with its recorded wording. Nothing here sends anything or reads the database, and no link or code
 * in a sample works.
 *
 * all() is what is shown. branches() holds the other paths through the same classes, which only the comparison needs.
 */
class EmailSamples
{
    private const GROUP = 'High Desert Hackers & Devs';

    private const WHEN = 'Wed, Jan 20, 6:00 PM';

    /** Kinds of event email, in the order they are shown. members_only goes only to people outside the group. */
    private const EVENT_KINDS = [
        'new_event', 'confirmed', 'offered', 'offer_lapsed', 'moved_up', 'changed', 'waiver_changed', 'cancelled', 'postponed',
        'rescheduled', 'restored', 'reminder', 'changed_series', 'cancelled_series', 'host_asked', 'invited', 'asks_to_come',
        'approved_waiting', 'not_approved',
    ];

    public static function person(): User
    {
        return (new User)->forceFill(['id' => 7, 'name' => 'Sample Person', 'email' => 'sample.person@example.org']);
    }

    /** @return array<string, Notification> */
    public static function all(): array
    {
        $page = url('/groups/high-desert-hackers-and-devs');
        $signed = "{$page}/email?signature=SAMPLE";
        $outsider = url('/email/answers/7?signature=SAMPLE');
        $event = "{$page}/events/SAMPLE";
        $topic = "{$page}/topics/SAMPLE";
        $group = self::GROUP;
        $inviter = 'Sample Administrator';

        $mails = [
            'second-step-code' => new N\SecondStepCode('482 913', url('/two-step/link/SAMPLE-TOKEN')),
            'sign-in-link' => new N\SignInLinkMail(url('/login/link/SAMPLE-TOKEN')),
            'password-reset' => new ResetPassword('SAMPLE-TOKEN'),
        ];
        foreach (['artist', 'editor', 'market_manager', 'organization_manager', 'resident', 'curator'] as $role) {
            $mails["invitation-{$role}"] = new N\UserInvitation('SAMPLE-TOKEN', $inviter, [$role]);
        }
        $mails += [
            'invitation-several' => new N\UserInvitation('SAMPLE-TOKEN', $inviter, ['editor', 'artist']),
            'invitation-collections' => new N\UserInvitation('SAMPLE-TOKEN', $inviter, ['resident'], ['Museums', 'Outdoors']),
            'email-change-confirm' => new N\ConfirmNewEmail(url('/settings/profile/email/confirm?signature=SAMPLE')),
            'email-change-requested' => new N\EmailChangeRequested('new.address@example.org'),
            'email-change-in-use' => new N\EmailInUse,
            'account-deletion-requested' => new N\AccountDeletionRequested(12),

            'wording-changed' => new N\EmailWordingChanged('sign-in-code', 'Sign-in code', false, 'Sample Administrator', now()),

            'art-waiting' => new N\ArtWaitingForReview('Sample Artist'),
            'art-reviewed-published' => new N\ArtReviewed(N\ArtReviewed::PUBLISHED),
            'art-reviewed-declined' => new N\ArtReviewed(N\ArtReviewed::DECLINED),
            'art-reviewed-declined-note' => new N\ArtReviewed(N\ArtReviewed::DECLINED, 'The photo is too small to show. Please send a larger one.'),
            'art-reviewed-photos' => new N\ArtReviewed(N\ArtReviewed::PHOTOS),
            'art-show-published' => new N\ArtReviewed(N\ArtReviewed::SHOW_PUBLISHED, '', 'Desert Light'),
            'art-show-declined' => new N\ArtReviewed(N\ArtReviewed::SHOW_DECLINED, 'The dates are not clear.', 'Desert Light'),
            'holiday-new' => new N\HolidaySignupWaiting(false),
            'holiday-change' => new N\HolidaySignupWaiting(true),
            'submissions-digest' => new N\PendingSubmissionsDigest(3, now()->subDays(2)->subHours(3)),

            'group-invitation' => new N\GroupInvitationMail($group, $inviter, 'SAMPLECODE', now()->addDays(7)),
            'group-invitation-reminder' => new N\GroupInvitationMail($group, $inviter, 'SAMPLECODE', now()->addDays(7), true),
            'group-signup-confirm' => new N\GroupSignupConfirmation($group, 'SAMPLE-TOKEN'),
            'group-account-exists' => new N\GroupAccountExists($group, 'SAMPLECODE'),
            'application-received' => new N\GroupApplicationMail('received', $group, "{$page}/applications", $signed, 'Sample Applicant'),
            'application-approved' => new N\GroupApplicationMail('approved', $group, $page, $signed),
            'application-declined' => new N\GroupApplicationMail('declined', $group, $page, $outsider, null, null, true),
            'application-declined-message' => new N\GroupApplicationMail('declined', $group, $page, $outsider, null, 'Thank you for asking. This group is not taking new members right now.', true),
            'group-welcome' => new N\GroupMessageMail($group, "Welcome to {$group}", "Glad you are here. We meet on the third Wednesday of each month.\n\nSay hello in the Conversations tab.", null, $page, $signed, false, true),
        ];
        foreach (self::EVENT_KINDS as $kind) {
            $mails["event-{$kind}"] = new N\GroupEventMail($kind, $group, 'Monthly meetup', self::WHEN, 'Hesperia Community Center', $event, $signed);
        }

        return $mails + [
            'event-cancelled-outsider' => new N\GroupEventMail('cancelled', $group, 'Monthly meetup', self::WHEN, null, $event, $outsider, true),
            'event-cancelled-reason' => new N\GroupEventMail('cancelled', $group, 'Monthly meetup', self::WHEN, 'Hesperia Community Center', $event, $signed, false, 'The hall is closed that week.'),
            'event-members_only' => new N\GroupEventMail('members_only', $group, 'Monthly meetup', self::WHEN, null, url('/groups'), $outsider, true),

            'conversation-new_topic' => new N\GroupReplyMail($group, 'Which editor do you use?', $topic, $signed, 'new_topic'),
            'conversation-mention' => new N\GroupReplyMail($group, 'Which editor do you use?', $topic, $signed, 'mention'),
            'conversation-reply' => new N\GroupReplyMail($group, 'Which editor do you use?', $topic, $signed, 'reply'),
            'announcement' => new N\GroupMessageMail($group, 'Room change for January', "The January meetup moves to the library annex.\nDoors open at 5:30 PM.", null, "{$page}/conversations", $signed),
            'announcement-event' => new N\GroupMessageMail($group, 'Bring a laptop', 'Please bring a laptop with a code editor installed.', 'Monthly meetup', "{$page}/conversations", $signed),
            'digest' => new N\GroupDigestMail([
                ['kind' => 'new_event', 'group' => $group, 'title' => 'Monthly meetup', 'url' => $event],
                ['kind' => 'reply', 'group' => $group, 'title' => 'Which editor do you use?', 'url' => $topic],
                ['kind' => 'announcement', 'group' => 'Startup Mojave', 'title' => 'Demo night', 'url' => $topic],
            ], [$group => $signed, 'Startup Mojave' => $signed], url('/settings/profile')),

            'question-received' => new N\GroupQuestionReceived($group, "{$page}/questions"),
            'question-answered' => new N\GroupQuestionAnswered($group, 'Do I need to bring my own laptop?', 'Yes. Power outlets are available.'),
            'report-received' => new N\ReportReceived(31, false, 'Spam', $group),
            'report-received-urgent' => new N\ReportReceived(32, true, 'Threat or danger', $group),
            'appeal-received' => new N\AppealReceived($group),
            'reports-digest' => new N\OpenReportsDigest(['URGENT. Threat or danger, in Startup Mojave, made December 21.', 'Spam, in High Desert Hackers & Devs, made December 19.'], 1),
            'confirm-details' => new N\ConfirmDetails('market', 'farmers market', 'Barstow Farmers Market', url('/details/open/market/1?signature=sample')),
            'held-items-one' => new N\ContentWaitingForReview(1, now()->subMinutes(20)),
            'held-items-many' => new N\ContentWaitingForReview(3, now()->subHours(5)),
        ];
    }

    /** @return array<string, Notification> */
    public static function branches(): array
    {
        $page = url('/groups/walkers');
        $signed = "{$page}/email?signature=SAMPLE";
        $outsider = url('/email/answers/7?signature=SAMPLE');
        $mails = [
            'invitation-no-role' => new N\UserInvitation('T', 'Sam', []),
            'invitation-all-roles' => new N\UserInvitation('T', 'Sam', ['artist', 'market_manager', 'organization_manager', 'editor', 'curator', 'administrator']),
            'invitation-one-collection' => new N\UserInvitation('T', 'Sam', ['artist', 'editor'], ['Museums']),
            'invitation-three-collections' => new N\UserInvitation('T', 'Sam', ['resident'], ['Museums', 'Outdoors', 'Find Help']),
            'art-photos-note' => new N\ArtReviewed(N\ArtReviewed::PHOTOS, 'Shorter, please.'),
            'art-published-note' => new N\ArtReviewed(N\ArtReviewed::PUBLISHED, 'Shorter, please.'),
            'art-show-published-note' => new N\ArtReviewed(N\ArtReviewed::SHOW_PUBLISHED, 'Lovely work.', 'Desert Light'),
            'art-show-declined-plain' => new N\ArtReviewed(N\ArtReviewed::SHOW_DECLINED, '', 'Desert Light'),
            'submissions-one' => new N\PendingSubmissionsDigest(1, now()->subHours(5)),
            'reports-one' => new N\OpenReportsDigest(['Spam, in Walkers, made December 19.'], 0),
            'reports-two-urgent' => new N\OpenReportsDigest(['One.', 'Two.', 'Three.'], 2),
            'held-items-hour' => new N\ContentWaitingForReview(2, now()->subMinutes(70)),
            'held-items-one-old' => new N\ContentWaitingForReview(1, now()->subHours(30)),
            'declined-member' => new N\GroupApplicationMail('declined', 'Walkers', $page, $signed),
            'approved-outsider' => new N\GroupApplicationMail('approved', 'Walkers', $page, $outsider, null, null, true),
            'message-outsider' => new N\GroupMessageMail('Walkers', 'Parking', "Use the north lot.\n\nIt is free.", 'Sunday walk', $page, $outsider, true),
            'digest-one' => new N\GroupDigestMail([['kind' => 'new_topic', 'group' => 'Walkers', 'title' => 'Shoes', 'url' => $page]], ['Walkers' => $signed], url('/settings/profile')),
            'digest-kinds' => new N\GroupDigestMail(array_map(
                fn (string $kind, int $n) => ['kind' => $kind, 'group' => $n % 2 ? 'Walkers' : 'Birders', 'title' => "Title {$n}", 'url' => $page],
                ['new_event', 'new_topic', 'mention', 'reply', 'announcement'], [1, 2, 3, 4, 5],
            ), ['Walkers' => $signed, 'Birders' => $signed], url('/settings/profile')),
            'question-long' => new N\GroupQuestionAnswered('Walkers', str_repeat('How far is it? ', 30), "Two miles.\nBring water."),
        ];
        foreach ([...self::EVENT_KINDS, 'members_only'] as $kind) {
            $mails["event-{$kind}-outsider-reason"] = new N\GroupEventMail($kind, 'Walkers', "Sunday\n walk", self::WHEN, null, $page, $outsider, true, ' The gate is closed. ');
        }

        return $mails;
    }
}
