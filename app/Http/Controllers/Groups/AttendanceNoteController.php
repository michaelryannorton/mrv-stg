<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Support\Groups\AttendanceNotes;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The question after an event: who came. What is sent is read by administrators only. */
class AttendanceNoteController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->asked($request, $group, $uuid);
        $data = $request->validate([
            'came' => 'nullable|array|max:500',
            'came.*' => 'integer',
            'others' => 'nullable|integer|min:0|max:1000',
        ]);
        $sent = AttendanceNotes::record($event, $request->user(), array_map('intval', $data['came'] ?? []), isset($data['others']) ? (int) $data['others'] : null);

        return back()->with($sent ? 'success' : 'error', __($sent ? 'groups.done.attendance_noted' : 'groups.refused.attendance_already_noted'));
    }

    /** Not now: nothing is written, and the question stays hidden from this person for the session. */
    public function later(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        AttendanceNotes::notNow($this->asked($request, $group, $uuid));

        return back();
    }

    private function asked(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event), 403);
        abort_unless(AttendanceNotes::open($group, $event), 404);

        return $event;
    }
}
