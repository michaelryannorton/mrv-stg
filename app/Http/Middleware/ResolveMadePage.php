<?php

namespace App\Http\Middleware;

use App\Models\Page;
use App\Models\PageRedirect;
use App\Services\Content\PageVersions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs first on the fallback route, the one that answers an address no other route does. It answers a 404 (or the
 * redirect from a made page's earlier address) before the session starts, so a bot asking for random addresses
 * starts no session, sets no cookie and writes nothing. Only an address with a live made page goes on; the version
 * to show is passed to the controller in the request. Registered before StartSession in bootstrap/app.php.
 */
class ResolveMadePage
{
    public const ATTRIBUTE = 'made_page_version';

    public function __construct(private PageVersions $versions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            abort(404);
        }

        $page = Page::where('made', true)->where('path', $path)->first();
        if ($page && $page->path === $path) {
            $live = $this->versions->live($page);
            abort_unless($live, 404);
            $request->attributes->set(self::ATTRIBUTE, $live);

            return $next($request);
        }

        $earlier = PageRedirect::where('from_path', $path)->first();
        $target = $earlier ? Page::where('made', true)->find($earlier->page_id) : null;
        abort_unless($target && $earlier->from_path === $path, 404);

        $query = $request->getQueryString();

        return redirect('/'.$target->path.($query ? '?'.$query : ''), 301);
    }
}
