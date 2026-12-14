<?php

namespace App\Support\Groups;

/** The secrets in invitations. Only their hashes are stored. */
class InviteCode
{
    /** No 0, O, 1, I or L, so a code read from a text message can be typed. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** Short enough to type, for a code that is passed on. */
    public const TYPED = 8;

    /** For a link sent by email, which nobody types. */
    public const LINKED = 32;

    public static function make(int $length): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /** As typed by a person: any case, with or without spaces and dashes. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }

    public static function display(string $code): string
    {
        return strlen($code) === self::TYPED ? substr($code, 0, 4).'-'.substr($code, 4) : $code;
    }
}
