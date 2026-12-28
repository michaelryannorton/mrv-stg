<?php

namespace App\Support\Emails;

use Illuminate\Support\Str;

/** Where a reply to an email goes: an address that fits what the email is about (`mail.replies`). */
class ReplyAddress
{
    /** How the names of the templates begin, by address. A template that is in none is a notice to the people who run the site. */
    private const KINDS = [
        'help' => ['sign-in-', 'password-reset', 'site-invitation', 'confirm-new-address', 'address-'],
        'groups' => ['group-', 'application-', 'event-', 'conversation-', 'announcement', 'question-'],
        'listings' => ['art-published', 'art-declined', 'art-photos', 'art-show-', 'confirm-details'],
    ];

    /** Null for a notice to administrators or reviewers, who answer on the site: a reply goes to the sending address. */
    public static function for(string $template): ?string
    {
        foreach (self::KINDS as $kind => $starts) {
            if (Str::startsWith($template, $starts)) {
                return config("mail.replies.{$kind}");
            }
        }

        return null;
    }
}
