<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupExportLog;
use App\Models\GroupMembership;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\MemberActivity;
use App\Support\Groups\PublicHosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Running a group: roles, removal, bans, leaving and handing the group on. */
class GroupMemberController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        $rules = $this->rules($user, $group);
        abort_unless($rules->managesMembers(), 403);
        $order = array_flip(GroupMembership::ROLES);
        $inactive = MemberActivity::inactiveUserIds($group);

        return Inertia::render('groups/members', [
            'inactiveDays' => MemberActivity::DAYS,
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'assignsRoles' => $rules->assignsRoles(),
            'offeredTo' => $group->ownership_offered_to,
            'roles' => GroupMembership::roleLabels(),
            // The list to take away, and who has taken one: for those who run the group.
            'exportUrl' => $rules->editsSettings() ? route('groups.members.export', $group->slug) : null,
            'downloads' => $rules->editsSettings()
                ? GroupExportLog::with('user:id,name')->where('community_group_id', $group->id)->latest('id')->limit(10)->get()
                    ->map(fn (GroupExportLog $row) => [
                        'id' => $row->id,
                        'name' => $row->user?->name,
                        'kind' => $row->kind,
                        'when' => $row->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('lll'),
                    ])
                : [],
            'members' => $group->activeMemberships()->with('user:id,name')->get()
                ->sortBy(fn (GroupMembership $m) => [$order[$m->role] ?? 9, mb_strtolower($m->user->name)])
                ->map(fn (GroupMembership $m) => [
                    'id' => $m->id,
                    'name' => $m->user->name,
                    'role' => $m->role,
                    'title' => $m->title,
                    'nickname' => $m->nickname,
                    'tag' => $m->member_tag,
                    'inactive' => in_array($m->user_id, $inactive, true),
                    'joined' => $m->joined_at?->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                    'you' => $m->user_id === $user->id,
                    'removable' => $rules->canRemove($m),
                    'offered' => $m->user_id === $group->ownership_offered_to,
                ])
                ->values(),
            'banned' => $group->memberships()->where('status', 'banned')->with('user:id,name')->get()
                ->map(fn (GroupMembership $m) => ['id' => $m->id, 'name' => $m->user->name, 'when' => $m->ended_at?->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll')])
                ->values(),
        ]);
    }

    /** The owner appoints co-organizers and moderators. Ownership moves only by an offer that is accepted. */
    public function update(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        $this->belongs($membership, $group);
        abort_unless($rules->assignsRoles() && $membership->role !== 'owner' && $membership->status === 'active', 403);

        $role = $request->validate(['role' => ['required', Rule::in(['co_organizer', 'moderator', 'member'])]])['role'];
        $group->appoint($membership->user, $role);
        ModerationLog::record('role', $group, $request->user(), $membership->user_id, GroupMembership::roleLabel($role, 'en'));

        return back()->with('success', __('groups.done.role_changed', ['name' => $membership->user->name, 'role' => Str::lower(GroupMembership::roleLabel($role))]));
    }

    /** A name for what a person does in the group, such as Treasurer. It gives no access. The owner and administrators set it. */
    public function title(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        $this->belongs($membership, $group);
        abort_unless($rules->assignsRoles() && $membership->status === 'active', 403);

        $title = $request->validate(['title' => ['nullable', 'string', 'max:60']])['title'] ?? null;
        $title = $title === null || trim($title) === '' ? null : trim($title);
        $membership->update(['title' => $title]);
        ModerationLog::record('title_set', $group, $request->user(), $membership->user_id, $title);

        return back()->with('success', __('groups.done.title_saved'));
    }

    public function remove(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        return $this->endMembership($request, $group, $membership, 'removed');
    }

    public function ban(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        return $this->endMembership($request, $group, $membership, 'banned');
    }

    /** A lifted ban leaves the person out; they need a new invitation to come back. */
    public function unban(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        $this->belongs($membership, $group);
        // Moderators remove; lifting a ban is for those who run the group.
        abort_unless($rules->editsSettings() && $membership->status === 'banned', 403);

        $membership->update(['status' => 'removed', 'role' => 'member']);
        ModerationLog::record('unbanned', $group, $request->user(), $membership->user_id);

        return back()->with('success', __('groups.done.ban_lifted', ['name' => $membership->user->name]));
    }

    public function leave(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $this->rules($user, $group);
        $membership = $group->membershipFor($user);
        abort_unless($membership !== null, 404);

        if ($membership->role === 'owner') {
            return back()->with('error', __('groups.refused.owner_cannot_leave'));
        }

        $group->end($membership, 'left');
        ModerationLog::record('left', $group, $user, $user->id);

        return redirect()->route('groups.index')->with('success', __('groups.done.left', ['group' => $group->name]));
    }

    public function offer(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        $this->belongs($membership, $group);
        abort_unless($rules->isOwner() && $membership->status === 'active' && $membership->user_id !== $request->user()->id, 403);

        $group->update(['ownership_offered_to' => $membership->user_id]);
        ModerationLog::record('offered', $group, $request->user(), $membership->user_id);

        return back()->with('success', __('groups.done.offered', ['name' => $membership->user->name]));
    }

    public function withdrawOffer(Request $request, CommunityGroup $group): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        abort_unless($rules->isOwner() || $request->user()->hasRole('administrator'), 403);

        ModerationLog::record('offer_withdrawn', $group, $request->user(), $group->ownership_offered_to);
        $group->update(['ownership_offered_to' => null]);

        return back()->with('success', __('groups.done.offer_withdrawn'));
    }

    public function respondToOffer(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $this->rules($user, $group);
        abort_unless($group->ownership_offered_to === $user->id && $group->membershipFor($user) !== null, 403);
        $accept = $request->validate(['accept' => 'required|boolean'])['accept'];

        if (! $accept) {
            $group->update(['ownership_offered_to' => null]);
            ModerationLog::record('offer_declined', $group, $user, $user->id);

            return back()->with('success', __('groups.done.declined'));
        }

        $group->appoint($user, 'owner');
        // The accept button says that leaders are named on the public page.
        PublicHosts::told($group, $user);
        ModerationLog::record('offer_accepted', $group, $user, $user->id);

        return back()->with('success', __('groups.done.now_own', ['group' => $group->name]));
    }

    /** A leader or host chooses whether public pages name them. */
    public function naming(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $this->rules($user, $group);
        abort_unless(PublicHosts::mayBeNamed($group, $user), 403);
        $named = $request->validate(['named' => 'required|boolean'])['named'];
        $group->activeMemberships()->where('user_id', $user->id)->update(['named_publicly' => $named]);

        return back()->with('success', __($named ? 'groups.done.named' : 'groups.done.unnamed'));
    }

    private function endMembership(Request $request, CommunityGroup $group, GroupMembership $membership, string $status): RedirectResponse
    {
        $rules = $this->rules($request->user(), $group);
        $this->belongs($membership, $group);
        abort_unless($membership->status === 'active' && $rules->canRemove($membership), 403);

        $group->end($membership, $status);
        ModerationLog::record($status, $group, $request->user(), $membership->user_id);

        return back()->with('success', __("groups.done.{$status}", ['name' => $membership->user->name]));
    }

    /** A person who cannot open the group is told it is not there. */
    private function rules(User $user, CommunityGroup $group): GroupRules
    {
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);

        return GroupRules::for($group, $user);
    }

    private function belongs(GroupMembership $membership, CommunityGroup $group): void
    {
        abort_unless($membership->community_group_id === $group->id, 404);
    }
}
