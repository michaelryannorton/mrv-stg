<?php

namespace App\Support\Safety;

use App\Models\User;
use Normalizer;

/**
 * Finds email addresses, web addresses, phone numbers and invitations to talk elsewhere in what someone wrote. Scammers
 * use these to lead people off the site, so a new account's post that holds one is held for review (see ContentHolds).
 *
 * The text is tidied first so that common ways of hiding a detail do not hide it: look-alike and full-width characters,
 * invisible characters, "name (at) example (dot) com". The site's own addresses and the hosts an administrator allows are
 * taken out before the patterns run. The patterns are regular expressions an administrator edits; each one is checked
 * before it is saved (see checkRule) and every one runs on at most MAX_LENGTH characters.
 */
class ContactScreen
{
    /** A text is read only this far, so that a very long post cannot be used to slow the check. */
    public const MAX_LENGTH = 20000;

    public const TLDS = 'com|net|org|info|biz|io|co|us|me|app|dev|xyz|ly|gl|link|to|cc|tv|ru|cn|top|club|online|site|shop|store|live|gg|edu|gov';

    /**
     * The keys of the enabled rules that this text matches; an empty list when it holds no contact detail.
     *
     * @return list<string>
     */
    public static function scan(string $text): array
    {
        $tidy = self::tidy(mb_substr($text, 0, self::MAX_LENGTH));
        $hits = [];
        foreach (SafetySettings::get('contact.rules') as $rule) {
            if (($rule['enabled'] ?? false) && @preg_match(self::regex($rule['pattern']), $tidy) === 1) {
                $hits[] = $rule['key'];
            }
        }

        return $hits;
    }

    /** The text with disguises undone and the allowed addresses taken out. */
    public static function tidy(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
        }
        // Zero-width and direction marks, soft hyphens and the byte order mark.
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
        // "(at)", "[dot]", "{ at }" and "name at example dot com".
        $text = preg_replace('/\s*[\(\[\{]\s*at\s*[\)\]\}]\s*/iu', '@', $text) ?? $text;
        $text = preg_replace('/\s*[\(\[\{]\s*dot\s*[\)\]\}]\s*/iu', '.', $text) ?? $text;
        $text = preg_replace('/\s+dot\s+('.self::TLDS.')\b/iu', '.$1', $text) ?? $text;
        $text = preg_replace('/(?<=[\w.+\-])\s+at\s+(?=[\w\-]+(?:\.[\w\-]+)*\.[a-z]{2,}\b)/iu', '@', $text) ?? $text;

        foreach (self::allowedHosts() as $host) {
            $quoted = preg_quote($host, '~');
            $text = preg_replace('~[\w.+\-]+@'.$quoted.'\b~iu', ' ', $text) ?? $text;
            $text = preg_replace('~(?:https?://)?(?:www\.)?'.$quoted.'\b(?:/\S*)?~iu', ' ', $text) ?? $text;
        }

        return $text;
    }

    /** @return list<string> the site's own host and the hosts an administrator allowed, in lower case */
    public static function allowedHosts(): array
    {
        $own = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), 'mojaverivervalley.org']);

        return array_values(array_unique(array_map('mb_strtolower', array_filter([...$own, ...(array) SafetySettings::get('contact.allowed_hosts', [])]))));
    }

    /** The pattern as a PHP regular expression: case-insensitive, Unicode, and safe to hold a ~ in. */
    public static function regex(string $pattern, bool $forCheck = false): string
    {
        // A pattern that is used is kept compiled, with or without the just-in-time compiler as it was first used. The
        // comment makes the copy used for checking a different one, so that it is always compiled without it.
        return '~'.str_replace('~', '\~', $pattern).($forCheck ? '(?#check)' : '').'~iu';
    }

    /**
     * Whether this person's posts are screened: an account under the age in the settings, or with too few posts kept.
     * Not the site's reviewers, and not those who run or moderate a group.
     */
    public static function covers(User $user): bool
    {
        if (SafetyAccess::review($user) || TrustTier::leads($user)) {
            return false;
        }
        $hours = (int) SafetySettings::get('contact.new_account_hours');
        $posts = (int) SafetySettings::get('contact.new_account_posts');

        return $user->created_at->gt(now()->subHours($hours)) || TrustTier::postsKept($user) < $posts;
    }

    /**
     * Why a rule cannot be saved, or null when it can: it is not a valid pattern, it matches nothing at all or everything,
     * it fails one of its own example strings, or it is slow on a hard case.
     *
     * @param  array{key?: string, label?: string, pattern?: string, must?: list<string>, must_not?: list<string>}  $rule
     */
    public static function checkRule(array $rule): ?string
    {
        // Without the just-in-time compiler and with a low backtracking limit, a pattern that would take very long fails at
        // once with an error instead of holding up the request. Set before the pattern is first used, since a compiled
        // pattern is kept.
        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '300000');
        try {
            return self::checkRuleBody($rule);
        } finally {
            ini_set('pcre.jit', $jit === false ? '1' : (string) $jit);
            ini_set('pcre.backtrack_limit', $limit === false ? '1000000' : (string) $limit);
        }
    }

    private static function checkRuleBody(array $rule): ?string
    {
        $pattern = (string) ($rule['pattern'] ?? '');
        if ($pattern === '' || mb_strlen($pattern) > 800) {
            return 'Write a pattern of up to 800 characters.';
        }
        $regex = self::regex($pattern, true);
        if (@preg_match($regex, '') === false) {
            return 'That is not a valid regular expression.';
        }
        if (preg_match($regex, '') === 1 || preg_match($regex, 'a') === 1 || preg_match($regex, ' ') === 1) {
            return 'That pattern matches ordinary text such as a single letter or a space, so it would hold nearly every post.';
        }
        foreach ((array) ($rule['must'] ?? []) as $sample) {
            if (preg_match($regex, self::tidy((string) $sample)) !== 1) {
                return 'It does not match “'.$sample.'”, which it must.';
            }
        }
        foreach ((array) ($rule['must_not'] ?? []) as $sample) {
            if (preg_match($regex, self::tidy((string) $sample)) === 1) {
                return 'It matches “'.$sample.'”, which it must not.';
            }
        }
        foreach (self::hardCases() as $case) {
            $started = microtime(true);
            $result = @preg_match($regex, $case);
            if ($result === false || preg_last_error() !== PREG_NO_ERROR || microtime(true) - $started > 0.1) {
                return 'That pattern is too slow on long text. Make it simpler.';
            }
        }

        return null;
    }

    /** @return list<string> long strings that make a badly written pattern take a very long time */
    private static function hardCases(): array
    {
        return [
            str_repeat('a', 5000),
            str_repeat('a', 5000).'!',
            str_repeat('a ', 3000).'!',
            str_repeat('1', 5000).'!',
            str_repeat('1 ', 3000).'!',
            str_repeat('a.', 3000).'!',
            str_repeat('a1 ', 3000),
            'a@'.str_repeat('a.', 3000),
            str_repeat('1-', 3000),
            str_repeat('(', 3000).str_repeat('a', 100),
            str_repeat('http://', 800),
        ];
    }

    /**
     * Tries a pattern that is not saved yet on a piece of text, after the checks that a saved pattern passes (apart from its
     * own example strings).
     *
     * @return array{error: string|null, matched: bool}
     */
    public static function tryPattern(string $pattern, string $text): array
    {
        $problem = self::checkRule(['pattern' => $pattern]);
        if ($problem !== null) {
            return ['error' => $problem, 'matched' => false];
        }

        return ['error' => null, 'matched' => preg_match(self::regex($pattern), self::tidy(mb_substr($text, 0, self::MAX_LENGTH))) === 1];
    }

    /**
     * What the saved patterns do to a piece of text: for the test box on the settings screen.
     *
     * @return array{tidied: string, hits: list<string>}
     */
    public static function test(string $text): array
    {
        return ['tidied' => self::tidy(mb_substr($text, 0, self::MAX_LENGTH)), 'hits' => self::scan($text)];
    }
}
