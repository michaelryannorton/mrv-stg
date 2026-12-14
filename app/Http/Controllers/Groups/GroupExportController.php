<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\Exports;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lists with people's details, taken away as CSV. */
class GroupExportController extends Controller
{
    public function members(Request $request, CommunityGroup $group): StreamedResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupRules::for($group, $user)->editsSettings(), 403);

        return Exports::members($group, $user);
    }

    public function event(Request $request, CommunityGroup $group, string $uuid): StreamedResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event), 403);

        return Exports::event($group, $event, $user);
    }
}
