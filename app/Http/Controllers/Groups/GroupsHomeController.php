<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Support\Groups\Appeals;
use App\Support\Groups\GroupCard;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Groups home: the person's own groups, and for an administrator the others too. */
class GroupsHomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);

        $roles = GroupMembership::where('user_id', $user->id)->where('status', 'active')->pluck('role', 'community_group_id');
        $isAdmin = $user->hasRole('administrator');

        $groups = CommunityGroup::query()
            ->when(! $isAdmin, fn ($q) => $q->whereIn('id', $roles->keys()))
            ->with('categories')
            ->withCount('activeMemberships')
            ->orderBy('name')
            ->get()
            // A draft is shown to its leaders and to administrators only.
            ->filter(fn (CommunityGroup $g) => $isAdmin || $g->status !== 'draft' || in_array($roles->get($g->id), GroupMembership::LEADERS, true));

        [$mine, $others] = $groups->partition(fn (CommunityGroup $g) => $roles->has($g->id));

        return Inertia::render('groups/index', [
            'groups' => $mine->map(fn (CommunityGroup $g) => GroupCard::for($g, $roles->get($g->id)))->values(),
            'others' => $others->map(fn (CommunityGroup $g) => GroupCard::for($g))->values(),
            'appeals' => Appeals::waitingFor($user)->count(),
        ]);
    }
}
