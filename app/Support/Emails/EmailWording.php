<?php

namespace App\Support\Emails;

use App\Services\Emails\SavedWording;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * The one place an email's words are read. The words are in lang/en/emails.php: `templates` holds each email's subject,
 * greeting, text above and below the button, button label and sign-off, and `phrases` holds the pieces that several
 * emails share or that depend on a count or a choice.
 *
 * An administrator can change the words on the Emails screen. What was published there is used in place of the words in
 * the file (App\Services\Emails\SavedWording), except for what EditableWording::LOCKED lists.
 *
 * A {name} in the words is replaced by a value. Values are put in once, so a value that itself reads "{name}" stays as
 * it is, and a plain string is treated as words from outside (EmailValue::text).
 */
class EmailWording
{
    /** @var array<string, true>|null the entries read since entriesOf() began */
    private static ?array $read = null;

    /**
     * The entries (templates and phrases) whose words an email uses.
     *
     * @return list<string>
     */
    public static function entriesOf(Notification $notification): array
    {
        self::$read = [];
        try {
            $notification->toMail(EmailSamples::person());

            return array_keys(self::$read);
        } finally {
            self::$read = null;
        }
    }

    /**
     * An email with a greeting, a text, a button and a text below it.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function message(string $template, array $values = [], ?string $buttonUrl = null): EmailMessage
    {
        $values = array_map(EmailValue::from(...), $values);
        $words = self::saved($template, $values) ?? self::template($template);
        $above = self::paragraphs($words['above'] ?? '', $values);
        $below = self::paragraphs($words['below'] ?? '', $values);

        $mail = self::start($template, $words, $values)
            ->greeting(self::inline($words['greeting'] ?? self::common('greeting'), $values))
            ->lines($above)
            ->salutation(self::inline($words['sign_off'] ?? self::common('sign_off'), $values));
        if ($buttonUrl !== null) {
            $mail->action(self::plain($words['button'], $values), $buttonUrl);
        }
        $mail->lines($below);

        return self::laidOut(
            $mail,
            $mail->subject,
            [EmailText::line(Str::squish($mail->greeting)), EmailText::markdown(implode("\n\n", $above))],
            [EmailText::markdown(implode("\n\n", $below)), EmailText::line(Str::squish($mail->salutation))],
        );
    }

    /**
     * A message from a group: an introduction, a heading, a body and a link to the site. The words and the values are
     * read as they were typed, not as Markdown, because people write the body.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function note(string $template, array $values, string $pageUrl, string $choicesUrl, bool $outsider): EmailMessage
    {
        $words = self::saved($template, $values) ?? self::template($template);
        $raw = array_map(fn ($value) => $value instanceof EmailValue ? implode("\n\n", $value->paragraphs) : $value, $values);
        $fill = fn (string $text) => trim(self::replace($text, $raw));
        $choices = EmailText::line(self::label($outsider ? 'note_choices_outsider' : 'note_choices', $raw))->linkedTo($choicesUrl);

        $mail = self::start($template, $words, array_map(EmailValue::from(...), $values))
            ->action($fill($words['button']), $pageUrl)
            ->unsubscribe($choicesUrl);

        return self::laidOut(
            $mail,
            Str::squish($fill($words['heading'])),
            [EmailText::typed($fill($words['intro'])), EmailText::typed($fill($words['body']))],
            [EmailText::typed($fill($words['below'] ?? '')), $choices, EmailText::typed($fill($words['sign_off'] ?? self::common('sign_off')))],
        );
    }

    /**
     * Puts an email's pieces into the layout they all share (resources/views/emails/message.blade.php).
     *
     * @param  list<EmailText>  $above
     * @param  list<EmailText>  $below
     */
    private static function laidOut(EmailMessage $mail, string $heading, array $above, array $below): EmailMessage
    {
        // After the subject, a list of messages shows how the text begins: the greeting would waste that.
        $begins = Str::squish(EmailText::join(count($above) > 1 ? array_slice($above, 1) : $above)->plain());

        return $mail->markdown('emails.message', [
            'heading' => EmailText::line($heading, '# '),
            'above' => EmailText::join($above),
            'below' => EmailText::join($below),
            'preheader' => Str::limit($begins, 140),
        ]);
    }

    /**
     * The subject line of an email as the code has it, for a caller that needs one before the email is made.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function subject(string $template, array $values): string
    {
        return self::plain(self::template($template)['subject'], array_map(EmailValue::from(...), $values));
    }

    /**
     * A phrase, as a value for an email or for another phrase.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function phrase(string $key, array $values = []): EmailValue
    {
        $values = array_map(EmailValue::from(...), $values);
        $saved = self::saved("phrases.{$key}", $values);

        return EmailValue::markdown(self::inline($saved['text'] ?? self::shared($key), $values));
    }

    /** The shared greeting or sign-off, as it is now. */
    public static function common(string $key): string
    {
        return self::saved("phrases.{$key}", [])['text'] ?? self::shared($key);
    }

    /** @param  array<string, string>  $raw  values as they are, for a view that escapes them */
    private static function label(string $key, array $raw): string
    {
        // Only what the phrase itself has a value for, whichever email it stands in.
        $values = array_intersect_key($raw, ['group' => true]);

        return self::replace(self::saved("phrases.{$key}", $values)['text'] ?? self::shared($key), $raw);
    }

    /** A phrase with one form for one thing (`one`) and another for more (`many`, which may use {count}). */
    public static function counted(string $key, int $count): EmailValue
    {
        return self::phrase($key.'.'.($count === 1 ? 'one' : 'many'), ['count' => (string) $count]);
    }

    /** @param  list<string>  $names  "one", "one and two", "one, two and three" */
    public static function listed(array $names): string
    {
        return count($names) > 1 ? implode(', ', array_slice($names, 0, -1)).' and '.array_slice($names, -1)[0] : ($names[0] ?? '');
    }

    /**
     * The words changed on the Emails screen, if this entry has any in use.
     *
     * @param  array<string, string|EmailValue>  $values
     * @return array<string, string>|null
     */
    private static function saved(string $entry, array $values): ?array
    {
        if (self::$read !== null) {
            self::$read[$entry] = true;
        }

        return app(SavedWording::class)->for($entry, array_keys($values));
    }

    /** @return array<string, string> */
    private static function template(string $template): array
    {
        $words = __("emails.templates.{$template}");
        if (! is_array($words)) {
            throw new \InvalidArgumentException("No email wording for \"{$template}\".");
        }

        return $words;
    }

    private static function shared(string $key): string
    {
        $words = __("emails.phrases.{$key}");
        if (! is_string($words) || $words === "emails.phrases.{$key}") {
            throw new \InvalidArgumentException("No email phrase \"{$key}\".");
        }

        return $words;
    }

    /**
     * @param  array<string, string>  $words
     * @param  array<string, EmailValue>  $values
     */
    private static function start(string $template, array $words, array $values): EmailMessage
    {
        $mail = new EmailMessage;
        $mail->template = $template;
        $mail->values = $values;
        if ($replies = ReplyAddress::for($template)) {
            $mail->replyTo($replies);
        }

        return $mail->subject(self::plain($words['subject'], $values));
    }

    /**
     * The paragraphs of a text, which are separated by blank lines. One that comes out empty is left out.
     *
     * @param  array<string, EmailValue>  $values
     * @return list<string>
     */
    private static function paragraphs(string $text, array $values): array
    {
        $lines = [];
        foreach (preg_split('/\n\s*\n/', trim($text)) as $paragraph) {
            $alone = preg_match('/^\{([a-z_]+)\}$/', $paragraph, $match) && isset($values[$match[1]]);
            array_push($lines, ...($alone ? $values[$match[1]]->paragraphs : [self::inline($paragraph, $values)]));
        }

        return array_values(array_filter($lines, fn (string $line) => trim($line) !== ''));
    }

    /** @param  array<string, EmailValue>  $values */
    private static function inline(string $text, array $values): string
    {
        return self::replace($text, array_map(fn (EmailValue $value) => implode(' ', $value->paragraphs), $values));
    }

    /**
     * For a subject or a button label, which are not read as Markdown.
     *
     * @param  array<string, EmailValue>  $values
     */
    private static function plain(string $text, array $values): string
    {
        return Str::squish(self::replace($text, array_map(fn (EmailValue $value) => $value->plain, $values)));
    }

    /** @param  array<string, string>  $values */
    private static function replace(string $text, array $values): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn (array $match) => $values[$match[1]] ?? $match[0], $text);
    }
}
