<?php

namespace App\Support\Safety;

use App\Models\User;
use Normalizer;

/**
 * Finds the offensive words an administrator listed (Safety, Settings) in what someone wrote. A text that holds one is held
 * for review in the same way as one that holds a contact detail (see ContentHolds); the writer is told nothing.
 *
 * Whole words are matched, so a word is not found inside a longer one. A word that ends in * also matches what follows it
 * ("fuck*" finds "fucking"). The text is tidied first so that common disguises do not hide a word: look-alike and
 * full-width letters, invisible characters, digits and symbols used as letters, repeated letters, dots or dashes between
 * letters, and letters spaced apart.
 */
class LanguageScreen
{
    public const MAX_WORDS = 300;

    /** Letters or digits, then letters, digits, spaces, hyphens and apostrophes; * may end it. At least 3 letters or digits. */
    public const WORD = '/^[\pL\pN][\pL\pN\' \-]{1,38}\*?$/u';

    /** Digits and symbols that stand in for a letter. */
    private const LOOKALIKES = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's'];

    /** Whether the person's text is read: everyone except the site's reviewers. */
    public static function covers(User $user): bool
    {
        return (bool) SafetySettings::get('contact.language.enabled', false) && ! SafetyAccess::review($user);
    }

    /** Whether the text holds a listed word. */
    public static function scan(string $text, ?array $words = null): bool
    {
        return self::found($text, $words) !== null;
    }

    /** The first listed word the text holds, or null. */
    public static function found(string $text, ?array $words = null): ?string
    {
        $words ??= (array) SafetySettings::get('contact.language.words', []);
        if ($words === []) {
            return null;
        }
        $tidy = self::tidy(mb_substr($text, 0, ContactScreen::MAX_LENGTH));
        foreach ($words as $word) {
            $regex = self::regex((string) $word);
            if ($regex !== null && @preg_match($regex, $tidy) === 1) {
                return (string) $word;
            }
        }

        return null;
    }

    /** The text in lower case with the disguises undone. */
    public static function tidy(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        }
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
        $text = mb_strtolower($text);
        $text = strtr($text, self::LOOKALIKES);
        // Letters spaced apart: "f u c k".
        $text = preg_replace_callback('/(?<![\pL\pN])\pL(?: \pL){2,}(?![\pL\pN])/u', fn (array $m) => str_replace(' ', '', $m[0]), $text) ?? $text;

        return $text;
    }

    /** The word as a regular expression, or null when it is not a usable word. */
    public static function regex(string $word): ?string
    {
        $word = mb_strtolower(trim($word));
        $prefix = str_ends_with($word, '*');
        $word = rtrim($word, '*');
        if (mb_strlen($word) < 3 || ! preg_match(self::WORD, $word.($prefix ? '*' : ''))) {
            return null;
        }
        $parts = [];
        foreach (preg_split('/\s+/u', $word) as $piece) {
            $letters = array_map(fn (string $c) => preg_quote($c, '~').'+', mb_str_split(strtr($piece, self::LOOKALIKES)));
            $parts[] = implode('[.\-_*]*', $letters);
        }
        $body = implode('\s+', $parts);

        return '~(?<![\pL\pN])'.$body.($prefix ? '' : '(?![\pL\pN])').'~u';
    }

    /** The words from the settings box: one a line, trimmed, in lower case, without repeats. @return list<string> */
    public static function parse(string $text): array
    {
        $words = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $word = mb_strtolower(trim($line));
            if ($word !== '') {
                $words[] = $word;
            }
        }

        return array_values(array_unique($words));
    }
}
