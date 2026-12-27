<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\MemberAccess;
use App\Support\Safety\ContentHolds;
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
                // What the person wrote last, also while the site holds it for review (see ContentHolds).
                'introduction' => ContentHolds::pendingText('intro', $membership->id) ?? $membership->introduction ?? '',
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
        $clean = array_map(fn ($value) => $value === null || trim($value) === '' ? null : trim($value), $data);
        $introduction = $clean['introduction'] ?? null;
        $pending = ContentHolds::pendingText('intro', $membership->id);
        if (! array_key_exists('introduction', $clean)) {
            // Not sent: left as it is.
        } elseif ($pending !== null && $introduction === $pending) {
            // Sent again as it was shown: still waiting, nothing to change.
            unset($clean['introduction']);
        } elseif ($introduction !== null && $introduction !== $membership->introduction
            && ContentHolds::holdField('intro', $membership->id, $group->id, $request->user(), $introduction)) {
            // A new account's introduction that holds contact details waits for a reviewer; the live one stays as it was.
            unset($clean['introduction']);
        } else {
            ContentHolds::replace('intro', $membership->id);
        }
        $membership->update($clean);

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
