<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\ModerationLog;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Leaders and hosts asking members to an event, and taking an invitation back. */
class EventInviteController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $data = $request->validate([
            'members' => 'required|array|max:200',
            'members.*' => ['integer', Rule::exists('group_memberships', 'id')->where('community_group_id', $group->id)->where('status', 'active')],
            'every_date' => 'boolean',
        ]);
        $every = (bool) ($data['every_date'] ?? false);
        // Asking to every date of a series is for someone who runs all of them.
        abort_if($every && ! GroupRules::for($group, $request->user())->changesSeries($event), 403);

        $added = EventInvites::add($event, $request->user(), $group->activeMemberships()->whereIn('id', $data['members'])->pluck('user_id'), $every);
        ModerationLog::record('event_invited', $group, $request->user(), null, $event->title);

        return back()->with('success', trans_choice('groups.done.invited', $added, ['count' => $added]));
    }

    public function destroy(Request $request, CommunityGroup $group, string $uuid, int $invite): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $row = EventInvites::for($event)->whereKey($invite)->firstOrFail();
        abort_if($row->group_series_id !== null && ! GroupRules::for($group, $request->user())->changesSeries($event), 403);
        EventInvites::remove($event, $row);
        ModerationLog::record('invite_removed', $group, $request->user(), $row->user_id, $event->title);

        return back()->with('success', __('groups.done.invite_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        $rules = GroupRules::for($group, $user);
        abort_unless($rules->managesEvent($event), EventInvites::sees($group, $event, $user) ? 403 : 404);
        // A host who is not shown the member list cannot pick from it.
        abort_unless($rules->editsSettings() || $group->showsMembersTo($user), 403);
        abort_unless($event->status === 'scheduled' && $event->start_at->isFuture(), 403);

        return $event;
    }
}
