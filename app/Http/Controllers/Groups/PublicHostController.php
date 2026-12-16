<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicHosts;
use Inertia\Inertia;
use Inertia\Response;

/** The page of a person who agreed to be named: only what a group's public page already says of them. */
class PublicHostController extends Controller
{
    public function __invoke(string $key): Response
    {
        $user = request()->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);

        $host = PublicHosts::page($key);
        abort_if($host === null, 404);

        return Inertia::render('groups/host', ['host' => $host]);
    }
}
