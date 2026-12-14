<?php

namespace App\Support\Content;

use App\Models\Page;
use App\Models\PageRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * The address of a page made in the editor. The rules keep addresses predictable and keep a made page from hiding a
 * page the code serves (or being hidden by one): an address the router already answers, or one that starts with a
 * folder served straight from public/, is refused.
 */
class PageAddress
{
    private const MAX_LENGTH = 80;

    private const MAX_PARTS = 3;

    /**
     * Names that are never a page's first part, besides the files and folders found in public/: the app's own areas
     * (so a made page is never taken for part of the admin, the account screens or the data endpoints), the data
     * endpoints, and the framework's.
     */
    private const RESERVED = [
        '_status', '.well-known', 'up', 'storage', 'build', 'route66', 'zip', 'fonts', 'images',
        'admin', 'content', 'curate', 'settings', 'data', 'port', 'dashboard', 'invitation', 'manage', 'my-artist-page',
        'groups', 'join', 'login', 'logout', 'register', 'email', 'verify-email', 'confirm-password', 'forgot-password', 'reset-password',
    ];

    /** The address as stored: no leading or trailing slash, lower case. */
    public static function normalize(string $typed): string
    {
        return strtolower(trim(trim($typed), '/'));
    }

    /**
     * What is wrong with an address that is already normalized, or null. $page is the page being renamed, whose own
     * earlier addresses and present one do not count against it.
     */
    public static function problem(string $path, ?Page $page = null): ?string
    {
        if ($path === '') {
            return 'Give the address the page will have, such as hiking or activities/hiking.';
        }
        if (strlen($path) > self::MAX_LENGTH) {
            return 'The address can be at most '.self::MAX_LENGTH.' characters.';
        }
        $parts = explode('/', $path);
        if (count($parts) > self::MAX_PARTS) {
            return 'The address can have at most '.self::MAX_PARTS.' parts separated by a slash.';
        }
        foreach ($parts as $part) {
            if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $part)) {
                return 'Use only lower-case letters, digits and single hyphens, with no empty part.';
            }
        }
        if (self::reserved($parts[0])) {
            return 'The site uses that address for something else. Choose another.';
        }
        if (self::answeredByCode($path)) {
            return 'The site already has a page at that address. Choose another.';
        }
        $made = Page::where('path', $path)->where('made', true);
        if ($page) {
            $made->whereKeyNot($page->id);
        }
        if ($made->exists()) {
            return 'Another page already has that address.';
        }
        $earlier = PageRedirect::where('from_path', $path);
        if ($page) {
            $earlier->where('page_id', '!=', $page->id);
        }
        if ($earlier->exists()) {
            return 'That was the earlier address of another page, which still sends visitors to it.';
        }

        return null;
    }

    /** True when a route written in the code answers a visitor at this address, whatever the method. */
    public static function answeredByCode(string $path): bool
    {
        $request = Request::create('/'.ltrim($path, '/'));
        foreach (Route::getRoutes()->getRoutes() as $route) {
            // The fallback route answers every address that no other route does; it is how made pages are served.
            if (! $route->isFallback && $route->matches($request, false)) {
                return true;
            }
        }

        return false;
    }

    private static function reserved(string $first): bool
    {
        if (in_array($first, self::RESERVED, true)) {
            return true;
        }

        return in_array($first, array_diff(scandir(public_path()) ?: [], ['.', '..']), true);
    }
}
