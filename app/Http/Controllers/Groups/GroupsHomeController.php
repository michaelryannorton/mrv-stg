<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireGroupTerms;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Support\Groups\Appeals;
use App\Support\Groups\GroupCard;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The directory of groups, open to anyone. A signed-in person also gets their own groups above it, and an
 * administrator the ones the directory leaves out. `?view=public` shows it as a person outside sees it.
 */
class GroupsHomeController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);

        $preview = $user !== null && $request->query('view') === 'public';
        $viewer = $preview ? null : $user;

        $roles = $viewer
            ? GroupMembership::where('user_id', $viewer->id)->where('status', 'active')->pluck('role', 'community_group_id')
            : collect();
        $isAdmin = (bool) $viewer?->hasRole('administrator');

        // A member's own groups are members' business, so the current terms come first.
        if ($roles->isNotEmpty() && ($away = RequireGroupTerms::turnAway($request))) {
            return $away;
        }

        $load = fn ($query) => $query->with('categories')->withCount('activeMemberships')->orderBy('name')->get();

        $mine = $roles->isEmpty() ? collect() : $load(CommunityGroup::whereIn('id', $roles->keys()))
            // A draft is shown to its leaders and to administrators only.
            ->filter(fn (CommunityGroup $g) => $isAdmin || $g->status !== 'draft' || in_array($roles->get($g->id), GroupMembership::LEADERS, true));

        $directory = PublicGroup::listed()->whereNotIn('id', $roles->keys())->with('categories')->orderBy('name')->get();

        $others = $isAdmin
            ? $load(CommunityGroup::whereNotIn('id', $roles->keys()->merge($directory->pluck('id'))))
            : collect();

        return Inertia::render('groups/index', [
            'groups' => $mine->map(fn (CommunityGroup $g) => GroupCard::for($g, $roles->get($g->id)))->values(),
            'directory' => $directory->map(PublicGroup::card(...))->values(),
            'others' => $others->map(fn (CommunityGroup $g) => GroupCard::for($g))->values(),
            'appeals' => $viewer ? Appeals::waitingFor($viewer)->count() : 0,
            'member' => $viewer !== null,
            'preview' => $preview,
        ]);
    }
}
