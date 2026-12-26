<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Support\ExternalUrl;
use App\Support\Groups\CheckIns;
use App\Support\Groups\EventAdmissions;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicGroup;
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
            'added' => CheckIns::added($event),
            'online' => EventAdmissions::hybrid($event) ? CheckIns::online($event) : null,
            'guestByGuest' => (bool) $event->settings?->guest_check_in,
            // Read out or shown to members who mark themselves present, where the event asks for it.
            'doorCode' => $event->settings?->require_code ? $event->settings->check_in_code : null,
            'groupPage' => in_array($group->visibility, ['public', 'listed'], true) && $group->status === 'active' ? PublicGroup::shortUrl($group) : null,
            // Who did not come, for those who run the event, once it is over.
            'summary' => GroupRules::for($group, $request->user())->managesEvent($event) ? CheckIns::summary($event) : null,
        ]);
    }

    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->forChecking($request, $group, $uuid);
        $data = $request->validate(['person' => 'nullable|integer', 'added' => 'nullable|integer', 'guest' => 'nullable|integer|min:0|max:20', 'present' => 'required|boolean']);
        abort_if(blank($data['person'] ?? null) && blank($data['added'] ?? null), 422);
        // A guest added by name, or one of the guests a member named.
        if (filled($data['added'] ?? null)) {
            abort_unless(CheckIns::markAdded($event, $data['added'], $data['present'], $request->user()), 404);

            return back();
        }
        // Only someone on this person's own list can be marked.
        abort_unless(in_array($data['person'], array_column(CheckIns::people($group, $event, $request->user()), 'id'), true), 404);
        if (filled($data['guest'] ?? null) || $request->has('guest')) {
            abort_unless(CheckIns::markGuest($event, $data['person'], (int) $data['guest'], $data['present'], $request->user()), 404);

            return back();
        }

        $data['present']
            ? EventCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $data['person']], ['checked_by' => $request->user()->id])
            : EventCheckin::where('event_id', $event->id)->where('user_id', $data['person'])->delete();

        return back();
    }

    /** Everyone going, and those added by name, marked present at once. */
    public function all(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->forChecking($request, $group, $uuid);
        $count = CheckIns::checkInAll($event, $request->user());

        return back()->with('success', trans_choice('groups.done.checked_in_all', $count, ['count' => $count]));
    }

    /** A new door code, replacing the one in use. */
    public function newCode(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->forChecking($request, $group, $uuid);
        abort_unless($event->settings?->require_code, 404);
        CheckIns::renewCode($event);

        return back()->with('success', __('groups.done.check_in_code_renewed'));
    }

    /** Someone who came to the door and was not on the list. */
    public function walkIn(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->forChecking($request, $group, $uuid);
        $data = $request->validate(['name' => 'required|string|max:80']);
        CheckIns::walkIn($event, $request->user(), $data['name']);

        return back()->with('success', __('groups.done.walked_in'));
    }

    /** A member going to the event marks themselves present, where the event allows it. */
    public function self(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless($group->membershipFor($request->user()) !== null, 403);
        $data = $request->validate(['code' => 'nullable|string|max:20']);
        $result = CheckIns::trySelf($event, $request->user(), $data['code'] ?? null);
        if ($result !== 'ok') {
            return back()->with('error', __('groups.refused.'.match ($result) {
                'wrong' => 'self_check_in_wrong_code',
                'paused' => 'self_check_in_paused',
                default => 'self_check_in',
            }));
        }

        return back()->with('success', __('groups.done.self_checked_in'));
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
