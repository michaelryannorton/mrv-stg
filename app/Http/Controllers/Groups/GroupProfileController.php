<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What a member says about themselves inside one group. Only that group's members see it; nothing public is sent it. */
class GroupProfileController extends Controller
{
    public function edit(Request $request, CommunityGroup $group): Response
    {
        $membership = $this->membership($request, $group);

        return Inertia::render('groups/profile', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'values' => [
                'nickname' => $membership->nickname ?? '',
                'introduction' => $membership->introduction ?? '',
                'member_tag' => $membership->member_tag ?? '',
            ],
        ]);
    }

    public function update(Request $request, CommunityGroup $group): RedirectResponse
    {
        $membership = $this->membership($request, $group);
        $data = $request->validate([
            'nickname' => ['nullable', 'string', 'max:40'],
            'introduction' => ['nullable', 'string', 'max:500'],
            'member_tag' => ['nullable', 'string', 'max:30'],
        ]);
        $membership->update(array_map(fn ($value) => $value === null || trim($value) === '' ? null : trim($value), $data));

        return back()->with('success', __('groups.done.profile_saved'));
    }

    private function membership(Request $request, CommunityGroup $group)
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $membership = $group->membershipFor($user);
        abort_unless($membership !== null, 404);

        return $membership;
    }
}
