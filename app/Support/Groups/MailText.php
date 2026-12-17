<?php

namespace App\Support\Groups;

use Illuminate\Support\Str;

/**
 * A name a person chose, made safe to put in an email, whose lines are read as Markdown.
 *
 * Parentheses stay: a Markdown link needs square brackets as well, and those are removed, as are the angle brackets of
 * an automatic link and the "://" of a bare address.
 */
class MailText
{
    public static function plain(string $value): string
    {
        return Str::squish(str_replace(['[', ']', '<', '>', '`', '*', '_', '#', '!', '|', '://'], ' ', $value));
    }
}
