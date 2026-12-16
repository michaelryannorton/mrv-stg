<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\GroupClosing;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The owner of a group, or an administrator, sets the day it closes or keeps it open. */
class GroupClosingController extends Controller
{
    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupClosing::mayClose($group, $user), 403);

        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $at = GroupClosing::endOfDay($data['day']);
        if ($at->lt(GroupClosing::earliest()) || $at->gt(GroupClosing::latest())) {
            return back()->withErrors(['day' => __('groups.closing.too_soon')]);
        }
        GroupClosing::schedule($group, $user, $data['day'], $data['note'] ?? null);

        return back()->with('success', __('groups.closing.set', ['day' => GroupClosing::dayText($group->refresh())]));
    }

    public function destroy(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupClosing::mayClose($group, $user) && $group->closing_at !== null, 403);
        GroupClosing::keepOpen($group, $user);

        return back()->with('success', __('groups.closing.kept'));
    }
}
