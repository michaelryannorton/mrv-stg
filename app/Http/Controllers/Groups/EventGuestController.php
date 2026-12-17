<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\ModerationLog;
use App\Support\Groups\EventGuests;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A leader or host putting someone on an event's list by name, and taking them off. */
class EventGuestController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless($event->status === 'scheduled', 404);
        $data = $request->validate(['name' => 'required|string|max:80', 'admission' => 'nullable|string|max:8']);

        if (EventGuests::add($event, $request->user(), $data['name'], false, $data['admission'] ?? null) === null) {
            return back()->with('error', __('groups.refused.no_room_for_name'));
        }
        ModerationLog::record('event_guest_added', $group, $request->user(), null, $event->title);

        return back()->with('success', __('groups.done.guest_added'));
    }

    public function destroy(Request $request, CommunityGroup $group, string $uuid, int $guest): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        EventGuests::remove($event, $event->addedGuests()->whereKey($guest)->firstOrFail());
        ModerationLog::record('event_guest_removed', $group, $request->user(), null, $event->title);

        return back()->with('success', __('groups.done.guest_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event), 403);
        abort_unless(EventInvites::sees($group, $event, $user) || GroupRules::for($group, $user)->managesEvent($event), 404);

        return $event;
    }
}
