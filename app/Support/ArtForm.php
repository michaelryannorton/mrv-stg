<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** The text boxes of the art forms: links and sources are written one to a line, as "Words | address". */
class ArtForm
{
    private const MAX_LINES = 12;

    /**
     * @return list<array{0: string, 1: string}> each line's words (may be empty) and its address
     *
     * @throws ValidationException when a line has no http or https address
     */
    public static function linkLines(?string $text, string $field): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text))));
        if (count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages([$field => 'Use at most '.self::MAX_LINES.' lines.']);
        }

        return array_map(function (string $line) use ($field) {
            $at = strrpos($line, '|');
            [$words, $address] = $at === false ? ['', $line] : [trim(substr($line, 0, $at)), trim(substr($line, $at + 1))];

            if (! preg_match('#^https?://[^\s<>"]+$#i', $address) || strlen($address) > 500) {
                throw ValidationException::withMessages([$field => "Each line needs a web address starting with http. This one does not: {$line}"]);
            }

            return [mb_substr($words, 0, 200), $address];
        }, $lines);
    }

    /** @param  list<array<string, string>>|null  $rows */
    public static function toText(?array $rows, string $words): string
    {
        return implode("\n", array_map(fn (array $row) => trim($row[$words].' | '.$row['url'], ' |'), $rows ?? []));
    }

    /** The name a link is shown under when none was written: the site's name from the address. */
    public static function siteName(string $url): string
    {
        return preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));
    }
}
