<?php

namespace App\Http\Middleware;

use App\Support\Collections\CollectionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `collection:outdoors`: the person may edit that collection (an administrator, an editor, or a member given that one collection).
 * `collection:public-art,art.manage`: or holds the named permission (for a screen shared by two kinds of record).
 */
class EnsureCollectionAccess
{
    public function handle(Request $request, Closure $next, string $key, ?string $orPermission = null): Response
    {
        $user = $request->user();
        abort_unless(CollectionAccess::canEdit($user, $key) || ($orPermission !== null && $user?->can($orPermission)), 403);

        return $next($request);
    }
}
