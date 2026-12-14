<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Support\ExternalUrl;
use App\Support\Groups\CheckIns;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Checking people in, the online link, and a person's own attendance. */
class EventAttendanceController extends Controller
{
    public function show(Request $request, CommunityGroup $group, string $uuid): Response
    {
        $event = $this->forChecking($request, $group, $uuid);

        return Inertia::render('groups/events/check-in', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => ['uuid' => $event->uuid, 'title' => $event->title, 'when' => GroupEvents::when($event)],
            'people' => CheckIns::people($group, $event, $request->user()),
        ]);
    }

    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->forChecking($request, $group, $uuid);
        $data = $request->validate(['person' => 'required|integer', 'present' => 'required|boolean']);
        // Only someone on this person's own list can be marked.
        abort_unless(in_array($data['person'], array_column(CheckIns::people($group, $event, $request->user()), 'id'), true), 404);

        $data['present']
            ? EventCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $data['person']], ['checked_by' => $request->user()->id])
            : EventCheckin::where('event_id', $event->id)->where('user_id', $data['person'])->delete();

        return back();
    }

    /** Sends a member on to the event's online link, noting that they opened it. */
    public function join(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $user = $request->user();
        $event = $this->find($request, $group, $uuid);
        $rules = GroupRules::for($group, $user);
        $member = $group->membershipFor($user) !== null;
        $url = ExternalUrl::web($event->join_url);
        $going = $event->responses()->where('user_id', $user->id)->where('answer', 'going')->exists();
        abort_unless($url !== null && $event->status === 'scheduled' && ($rules->managesEvent($event) || ($member && (! $event->settings?->hide_location || $going))), 404);

        if ($member) {
            DB::table('event_joins')->insertOrIgnore(['event_id' => $event->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return redirect()->away($url);
    }

    /** The person's own record, which nobody else is shown. */
    public function history(Request $request): Response
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);

        return Inertia::render('groups/attendance', ['events' => CheckIns::history($request->user())]);
    }

    private function forChecking(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->checksIn($event) && CheckIns::isOpen($event), 403);

        return $event;
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);

        $event = $group->events()->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $user), 404);

        return $event;
    }
}
