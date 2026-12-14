<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Support\Groups\MemberAccess;
use App\Support\Manual;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The manual's parts about Groups, for the signed-in layout. A member of a group cannot open the whole manual. */
class GroupHelpController extends Controller
{
    public function __invoke(Request $request, Manual $manual): Response
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);

        return Inertia::render('groups/help', [
            'parts' => array_values(array_filter($manual->partsFor($request->user()), fn (array $part) => in_array($part['audience'], ['groups', 'leaders'], true))),
        ]);
    }
}
