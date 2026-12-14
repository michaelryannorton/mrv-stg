<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\ModerationLog;
use App\Support\Groups\EventHosts;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicHosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leaders asking people to host or help, and those people answering or stepping down. */
class EventHostController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->schedulesEvents(), 403);
        $data = $request->validate([
            'membership' => ['required', 'integer', Rule::exists('group_memberships', 'id')->where('community_group_id', $group->id)->where('status', 'active')],
            'role' => ['required', Rule::in(EventHost::ROLES)],
            'every_date' => 'boolean',
        ]);
        $member = $group->activeMemberships()->with('user')->findOrFail($data['membership'])->user;

        $row = EventHosts::ask($event, $request->user(), $member, $data['role'], (bool) ($data['every_date'] ?? false));
        ModerationLog::record($data['role'] === 'host' ? 'host_asked' : 'helper_added', $group, $request->user(), $member->id, $event->title);

        return back()->with('success', __($row->status === 'invited' ? 'groups.done.host_asked' : 'groups.done.host_added', ['name' => $member->name]));
    }

    public function respond(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $row = EventHosts::invitation($event, $request->user());
        abort_if($row === null || $group->membershipFor($request->user()) === null, 403);

        if ($request->validate(['accept' => 'required|boolean'])['accept']) {
            $row->update(['status' => 'accepted']);
            // The accept button says that hosts are named on public pages.
            if ($row->role === 'host') {
                PublicHosts::told($group, $request->user());
            }

            return back()->with('success', __('groups.done.host_accepted'));
        }
        $row->delete();

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.host_declined'));
    }

    /** A leader takes anyone off; a host or helper may step down. */
    public function destroy(Request $request, CommunityGroup $group, string $uuid, int $host): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $row = EventHosts::for($event)->whereKey($host)->firstOrFail();
        $user = $request->user();
        abort_unless($row->user_id === $user->id || GroupRules::for($group, $user)->schedulesEvents(), 403);
        $row->delete();
        ModerationLog::record('host_removed', $group, $user, $row->user_id, $event->title);

        return back()->with('success', __('groups.done.host_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);

        return $group->events()->where('events.uuid', $uuid)->firstOrFail();
    }
}
