<?php

namespace App\Support\Emails;

use App\Support\Groups\MailText;
use Illuminate\Support\Str;

/** Something put into an email in place of a {name}. */
final class EmailValue
{
    /** @param list<string> $paragraphs as Markdown */
    private function __construct(public readonly string $plain, public readonly array $paragraphs) {}

    /** Words from outside the code, such as a name or a title: shown as they are, never read as formatting or a link. */
    public static function text(string $value): self
    {
        return new self(Str::squish($value), [MailText::plain($value)]);
    }

    /**
     * An email address, shown exactly as it is where that is safe. MailText::plain() would turn john_smith@… into
     * "john smith@…". An address with other marks in it, or with underscores that would read as italics (_john_@…), is
     * cleaned like any other words from outside.
     */
    public static function address(string $value): self
    {
        $withoutUnderscores = str_replace('_', '', $value);
        $italics = preg_match('/(?<![\p{L}\p{N}])_.*_(?![\p{L}\p{N}])/u', $value) !== 0;

        return ! $italics && MailText::plain($withoutUnderscores) === $withoutUnderscores ? self::markdown($value) : self::text($value);
    }

    /** Words the code made or staff wrote, such as a time, an address of the site or a finished phrase: read as Markdown. */
    public static function markdown(string $value): self
    {
        return new self(Str::squish($value), [$value]);
    }

    /**
     * Several paragraphs, for a {name} that stands alone in its paragraph.
     *
     * @param  list<string>  $paragraphs  as Markdown
     */
    public static function paragraphs(array $paragraphs): self
    {
        return new self(Str::squish(implode(' ', $paragraphs)), $paragraphs);
    }

    public static function nothing(): self
    {
        return new self('', []);
    }

    /** The value without its Markdown marks: the words of a link, not its address. */
    public function words(): string
    {
        return str_replace('**', '', preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $this->plain));
    }

    public static function from(string|self $value): self
    {
        return is_string($value) ? self::text($value) : $value;
    }
}
