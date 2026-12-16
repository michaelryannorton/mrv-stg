<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\ActivityFeed;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The last month of a group, for its members. */
class GroupActivityController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user) && ($group->membershipFor($user) !== null || $user->hasRole('administrator')), 404);

        return Inertia::render('groups/activity', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'items' => ActivityFeed::for($group, $user),
            'days' => ActivityFeed::DAYS,
        ]);
    }
}
