<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CommunityGroup;
use App\Support\Groups\GroupClosing;
use App\Support\Groups\GroupDetails;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupPictures;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A group's own leaders editing what it says about itself. Its name, address and status stay with an
 * administrator, who reviews new groups.
 */
class GroupSettingsController extends Controller
{
    public function edit(Request $request, CommunityGroup $group): Response
    {
        $this->authorizeLeader($request, $group);

        return Inertia::render('groups/settings', [
            'group' => GroupDetails::formValues($group),
            'mayChooseAccess' => GroupRules::for($group, $request->user())->setsAccess(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            // The closing day, for the owner and administrators, who alone may set or withdraw it.
            'closing' => [
                'may' => GroupClosing::mayClose($group, $request->user()) || ($group->closing_at !== null && GroupRules::for($group, $request->user())->assignsRoles()),
                'day' => $group->closing_at?->copy()->setTimezone(GroupEvents::ZONE)->toDateString(),
                'dayText' => GroupClosing::dayText($group),
                'note' => $group->closing_note,
                'earliest' => GroupClosing::earliest()->toDateString(),
                'latest' => GroupClosing::latest()->toDateString(),
            ],
        ]);
    }

    public function update(Request $request, CommunityGroup $group, GroupPictures $pictures): RedirectResponse
    {
        $this->authorizeLeader($request, $group);

        $data = $request->validate(GroupDetails::rules());
        // Who outside can see the group, and how people join it, are changed only by an administrator or a leader allowed to; sending the value it already has is not a change.
        $mayChange = GroupRules::for($group, $request->user())->setsAccess();
        if (isset($data['visibility']) && $data['visibility'] !== $group->visibility && ! $mayChange) {
            throw ValidationException::withMessages(['visibility' => __('groups.refused.visibility_not_allowed')]);
        }
        if (isset($data['admission']) && $data['admission'] !== $group->admission && ! $mayChange) {
            throw ValidationException::withMessages(['admission' => __('groups.refused.admission_not_allowed')]);
        }
        $data = GroupDetails::settleQuestions(GroupDetails::settleAdmission($data, $group));
        $admissionBefore = $group->admission;
        unset($data['category_ids'], $data['picture']);
        $data['links'] = array_values($data['links'] ?? []);
        $group->update($data);
        GroupDetails::logAdmission($group, $admissionBefore, $request->user());
        GroupDetails::saveExtras($request, $group, $pictures);

        return redirect()->route('groups.settings.edit', $group->slug)->with('success', __('groups.done.saved'));
    }

    private function authorizeLeader(Request $request, CommunityGroup $group): void
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupRules::for($group, $user)->editsSettings(), 403);
    }
}
