<?php

namespace App\Support\Groups;

/** A group's or event's picture as a link preview wants it. Its height is not stored, so only the address is given. */
class SharePicture
{
    /** @param  array{src: string}|null  $picture */
    public static function of(?array $picture, string $alt): ?array
    {
        return $picture === null ? null : ['url' => url($picture['src']), 'alt' => $alt];
    }
}
