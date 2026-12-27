<?php

namespace App\Support\Emails;

use Illuminate\Support\Str;

/**
 * The one place an email's words are read. The words are in lang/en/emails.php: `templates` holds each email's subject,
 * greeting, text above and below the button, button label and sign-off, and `phrases` holds the pieces that several
 * emails share or that depend on a count or a choice.
 *
 * A {name} in the words is replaced by a value. Values are put in once, so a value that itself reads "{name}" stays as
 * it is, and a plain string is treated as words from outside (EmailValue::text).
 */
class EmailWording
{
    /**
     * An email in the standard layout.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function message(string $template, array $values = [], ?string $buttonUrl = null): EmailMessage
    {
        $words = self::template($template);
        $values = array_map(EmailValue::from(...), $values);

        $mail = self::start($template, $words, $values);
        $mail->greeting(self::inline($words['greeting'] ?? self::shared('greeting'), $values));
        foreach (self::paragraphs($words['above'] ?? '', $values) as $line) {
            $mail->line($line);
        }
        if ($buttonUrl !== null) {
            $mail->action(self::plain($words['button'], $values), $buttonUrl);
        }
        foreach (self::paragraphs($words['below'] ?? '', $values) as $line) {
            $mail->line($line);
        }
        // An email that sets no sign-off of its own gets the shared one; false leaves the layout's own closing words.
        $signOff = $words['sign_off'] ?? self::shared('sign_off');

        return $signOff === false ? $mail : $mail->salutation(self::inline($signOff, $values));
    }

    /**
     * An email in the plain layout for a message from a group: an introduction, a heading, a body, and a link to the site.
     * Its views escape the values, so words from outside go in as they were written.
     *
     * @param  array<string, string|EmailValue>  $values
     */
    public static function note(string $template, array $values, string $pageUrl, string $choicesUrl, bool $outsider): EmailMessage
    {
        $words = self::template($template);
        $raw = array_map(fn ($value) => $value instanceof EmailValue ? implode("\n\n", $value->paragraphs) : $value, $values);
        $fill = fn (string $text) => trim(self::replace($text, $raw));

        return self::start($template, $words, array_map(EmailValue::from(...), $values))
            ->view(['emails.group-message', 'emails.group-message-text'], [
                'intro' => $fill($words['intro']),
                'heading' => self::replace($words['heading'], $raw),
                'body' => $fill($words['body']),
                'pageUrl' => $pageUrl,
                'see' => $fill($words['button']),
                'closing' => $fill($words['below']),
                'settingsUrl' => $choicesUrl,
                'settingsLabel' => $fill(self::shared($outsider ? 'note_choices_outsider' : 'note_choices')),
                'signOff' => $words['sign_off'] ?? self::shared('sign_off'),
            ])
            ->unsubscribe($choicesUrl);
    }

    /**
     * The subject line of an email, for a caller that needs it before the email is made.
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
        return EmailValue::markdown(self::inline(self::shared($key), array_map(EmailValue::from(...), $values)));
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

    /** @return array<string, string|false> */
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
     * @param  array<string, string|false>  $words
     * @param  array<string, EmailValue>  $values
     */
    private static function start(string $template, array $words, array $values): EmailMessage
    {
        $mail = new EmailMessage;
        $mail->template = $template;
        $mail->values = $values;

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
