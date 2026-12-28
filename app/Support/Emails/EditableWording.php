<?php

namespace App\Support\Emails;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * What can be changed on the Emails screen: the words of an email (an entry named after its template in
 * lang/en/emails.php) and the phrases emails share (an entry named "phrases." and the phrase's key).
 */
class EditableWording
{
    /**
     * Emails with a code, a sign-in or a one-time link, or about the safety of an account. Publishing a change to one
     * takes the administrator's password, and the other administrators are told by email.
     */
    public const GUARDED = [
        'sign-in-code', 'sign-in-link', 'password-reset', 'site-invitation', 'confirm-new-address', 'address-in-use',
        'address-change-notice', 'group-invitation', 'group-invitation-reminder', 'group-signup-confirm', 'group-account-exists',
        'confirm-details',
    ];

    /** The start of the key of a phrase that a guarded email uses. */
    private const GUARDED_PHRASES = ['greeting', 'sign_off', 'invitation_'];

    /** Sent with the words in the code only: the notice that a guarded email was changed, and a phrase of a hidden section. */
    public const LOCKED = ['wording-changed', 'phrases.invitation_holiday'];

    /**
     * Parts an email may not lose: what another person wrote, the way to stop or change the email, and in a guarded one
     * the code, how long it works, who invites and which address was asked for.
     */
    private const REQUIRED = [
        'choices', 'summary_link', 'items', 'report_list', 'message', 'reply', 'leaders_message', 'note', 'reason',
        'code', 'minutes', 'hours', 'days', 'expires', 'email', 'invitation', 'collections', 'inviter',
    ];

    /** Values that are an address, and so can be where a link goes. */
    public const ADDRESSES = ['summary_link', 'link'];

    private const PHRASES = [
        'greeting' => 'Greeting of an email that has none of its own',
        'sign_off' => 'Sign-off of an email that has none of its own',
        'choices' => 'Link to a member’s email choices',
        'choices_outsider' => 'Link that stops group email, for a person who is not a member',
        'note_choices' => 'The same link in announcements, welcomes and join requests',
        'note_choices_outsider' => 'The same link in announcements, for a person who is not a member',
        'event_reason' => 'Event emails: the reason a leader gave',
        'event_where' => 'Event emails: the place',
        'leaders_message' => 'Request not approved: what the leaders wrote',
        'reviewer_note' => 'Artist emails: the reviewer’s note',
        'digest_things.one' => 'Summary: one new thing',
        'digest_things.many' => 'Summary: several new things',
        'digest_group' => 'Summary: the name above a group’s list',
        'digest_item' => 'Summary: one line of the list',
        'digest_kind.new_event' => 'Summary: a new event',
        'digest_kind.new_topic' => 'Summary: a new conversation',
        'digest_kind.mention' => 'Summary: a message for everyone',
        'digest_kind.reply' => 'Summary: a new reply',
        'digest_kind.announcement' => 'Summary: an announcement',
        'submissions.one' => 'Submissions waiting: one, in the subject',
        'submissions.many' => 'Submissions waiting: several, in the subject',
        'submissions_are.one' => 'Submissions waiting: one, in the text',
        'submissions_are.many' => 'Submissions waiting: several, in the text',
        'reports.one' => 'Reports waiting: one',
        'reports.many' => 'Reports waiting: several',
        'reports_urgent' => 'Reports waiting: how many are urgent',
        'held.one' => 'Held posts: one, in the subject',
        'held.many' => 'Held posts: several, in the subject',
        'held_are.one' => 'Held posts: one, in the text',
        'held_are.many' => 'Held posts: several, in the text',
        'held_oldest.new' => 'Held posts: the oldest is under an hour old',
        'held_oldest.hour' => 'Held posts: the oldest is about an hour old',
        'held_oldest.hours' => 'Held posts: the oldest is several hours old',
        'invitation_role.artist' => 'Invitation to the site: an artist',
        'invitation_role.editor' => 'Invitation to the site: an editor',
        'invitation_role.market_manager' => 'Invitation to the site: a market manager',
        'invitation_role.organization_manager' => 'Invitation to the site: an organization manager',
        'invitation_role.resident' => 'Invitation to the site: a resident',
        'invitation_role.other' => 'Invitation to the site: any other role',
        'invitation_roles' => 'Invitation with several roles: the first sentence',
        'invitation_each.artist' => 'Invitation with several roles: what an artist does',
        'invitation_each.editor' => 'Invitation with several roles: what an editor does',
        'invitation_each.market_manager' => 'Invitation with several roles: what a market manager does',
        'invitation_each.organization_manager' => 'Invitation with several roles: what an organization manager does',
        'invitation_each.other' => 'Invitation with several roles: what any other role does',
        'invitation_collections' => 'Invitation to the site: the collections to work on',
    ];

    public static function isLocked(string $entry): bool
    {
        return in_array($entry, self::LOCKED, true);
    }

    public static function isGuarded(string $entry): bool
    {
        return in_array($entry, self::GUARDED, true)
            || (str_starts_with($entry, 'phrases.') && Str::startsWith(Str::after($entry, 'phrases.'), self::GUARDED_PHRASES));
    }

    /** The words in the code, or null for an entry that does not exist. @return array<string, string>|null */
    public static function original(string $entry): ?array
    {
        if (str_starts_with($entry, 'phrases.')) {
            $text = Arr::get(__('emails.phrases'), Str::after($entry, 'phrases.'));

            return is_string($text) ? ['text' => $text] : null;
        }
        $words = __('emails.templates')[$entry] ?? null;

        return is_array($words) ? array_filter($words, is_string(...)) : null;
    }

    public static function fingerprint(string $entry): string
    {
        return hash('sha256', json_encode(self::original($entry)));
    }

    /**
     * The boxes an entry has. `kind`: line (one line), text (several lines, as typed), markdown, or phrase (one line,
     * with a link or bold words only where the original has them).
     *
     * @return list<array{name: string, label: string, kind: string, optional: bool, max: int, help: string}>
     */
    public static function fields(string $entry): array
    {
        $words = self::original($entry) ?? [];
        $field = fn (string $name, string $label, string $kind, int $max, bool $optional = false, string $help = '') => compact('name', 'label', 'kind', 'optional', 'max', 'help');
        if (str_starts_with($entry, 'phrases.')) {
            return [$field('text', 'Words', 'phrase', str_starts_with($entry, 'phrases.invitation_') ? 600 : 300, false, match (true) {
                str_contains($words['text'], '](') => 'The words in [square brackets] are the link. Leave what is in (round brackets) as it is.',
                str_contains($words['text'], '**') => 'The words between ** and ** are bold.',
                default => '',
            })];
        }
        $shared = ['greeting' => EmailWording::common('greeting'), 'sign_off' => EmailWording::common('sign_off')];
        $signOff = $field('sign_off', 'Sign-off', 'line', 150, true, "Leave it empty for the shared one: “{$shared['sign_off']}”.");
        if (isset($words['intro'])) {
            return [
                $field('subject', 'Subject', 'line', 150),
                $field('heading', 'Heading', 'line', 150),
                $field('intro', 'First line', 'text', 500),
                $field('body', 'Text', 'text', 5000),
                $field('button', 'Button', 'line', 60, false, 'Where the button goes cannot be changed.'),
                $field('below', 'Text below the button', 'text', 2000, true),
                $signOff,
            ];
        }

        return array_values(array_filter([
            $field('subject', 'Subject', 'line', 150, false, 'It is also the heading at the top of the email.'),
            $field('greeting', 'Greeting', 'line', 150, true, "Leave it empty for the shared one: “{$shared['greeting']}”."),
            $field('above', isset($words['button']) ? 'Text above the button' : 'Text', 'markdown', 5000),
            isset($words['button']) ? $field('button', 'Button', 'line', 60, false, 'Where the button goes cannot be changed.') : null,
            isset($words['button']) ? $field('below', 'Text below the button', 'markdown', 5000, true) : null,
            $signOff,
        ]));
    }

    /**
     * The {names} an entry can use, each with what it is and a sample.
     *
     * @param  list<string>  $samples  the samples that show it
     * @return list<array{name: string, about: string, sample: string, address: bool}>
     */
    public static function values(string $entry, array $samples): array
    {
        $names = array_fill_keys(self::names(implode(' ', self::original($entry) ?? [])), '');
        if (! str_starts_with($entry, 'phrases.')) {
            foreach ($samples as $id) {
                foreach (self::preview($id)->values as $name => $value) {
                    // One that is empty in each sample, and that the original does not use, has no use here.
                    if ($value->plain !== '') {
                        $names[$name] = ($names[$name] ?? '') ?: Str::limit($value->words(), 160);
                    }
                }
            }
        }

        return array_map(fn (string $name, string $sample) => [
            'name' => $name,
            'about' => EmailCatalog::VALUES[$name] ?? '',
            'sample' => $sample,
            'address' => in_array($name, self::ADDRESSES, true),
        ], array_keys($names), $names);
    }

    /** The {names} that must stay somewhere in the entry. @return list<string> */
    public static function required(string $entry): array
    {
        $names = self::names(implode(' ', self::original($entry) ?? []));

        // A phrase is made of its parts, so it keeps each of them.
        return str_starts_with($entry, 'phrases.') ? $names : array_values(array_intersect($names, self::REQUIRED));
    }

    /** @return list<string> */
    public static function names(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $found);

        return array_values(array_unique($found[1]));
    }

    /** @return array<string, string> entry => what it is, for the phrases that can be changed */
    public static function phrases(): array
    {
        return array_combine(array_map(fn (string $key) => "phrases.{$key}", array_keys(self::PHRASES)), self::PHRASES);
    }

    /**
     * The samples that show each entry, from the emails that are shown: entry => [sample => its label].
     *
     * @return array<string, array<string, string>>
     */
    public static function samples(): array
    {
        $all = EmailSamples::all();
        $found = [];
        foreach (EmailCatalog::shown() as $section) {
            foreach ($section['emails'] as $email) {
                foreach ($email['samples'] as $id => $label) {
                    foreach (EmailWording::entriesOf($all[$id]) as $entry) {
                        $found[$entry][$id] = count($email['samples']) > 1 ? "{$email['title']}: {$label}" : $email['title'];
                    }
                }
            }
        }
        // A phrase for a case that the samples shown do not have, such as "one new thing" and not several.
        foreach (EmailSamples::branches() as $id => $notification) {
            foreach (array_diff(EmailWording::entriesOf($notification), array_keys($found)) as $entry) {
                if (str_starts_with($entry, 'phrases.')) {
                    $found[$entry] = [$id => 'Sample'];
                }
            }
        }

        return $found;
    }

    /** One of the samples that samples() names, as it would arrive. */
    public static function preview(string $sample): EmailPreview
    {
        return EmailPreview::of((EmailSamples::all() + EmailSamples::branches())[$sample]);
    }
}
