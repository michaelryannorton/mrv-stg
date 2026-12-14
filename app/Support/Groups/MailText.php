<?php

namespace App\Support\Groups;

use Illuminate\Support\Str;

/** A name a person chose, made safe to put in an email, whose lines are read as Markdown. */
class MailText
{
    public static function plain(string $value): string
    {
        return Str::squish(str_replace(['[', ']', '(', ')', '<', '>', '`', '*', '_', '#', '!', '|', '://'], ' ', $value));
    }
}
