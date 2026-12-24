<?php

namespace App\Http\Middleware;

use App\Support\Collections\CollectionAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `collection:outdoors`: the person may edit that collection (an administrator, an editor, or a member given that one collection). */
class EnsureCollectionAccess
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless(CollectionAccess::canEdit($request->user(), $key), 403);

        return $next($request);
    }
}
