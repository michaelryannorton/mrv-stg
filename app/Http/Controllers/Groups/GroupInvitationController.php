<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\Blocks;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use App\Support\Groups\InviteCode;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A group's invitations. Its owner and co-organizers invite members; an administrator may give any role. */
class GroupInvitationController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $this->authorizeInviter($request->user(), $group);
        $leader = $group->mayInvite($request->user());
        // Flashed by store(), so it is shown on the next page load only.
        $code = $request->session()->get('new_code');
        $hidden = Blocks::hiddenFrom($request->user());

        return Inertia::render('groups/invitations', [
            'group' => ['name' => $group->name, 'slug' => $group->slug, 'url' => PublicGroup::shortUrl($group)],
            'roles' => $this->rolesFor($request->user()),
            // Ordinary members, where the group allows it, send to one address at a time and see only their own.
            'canMakeCodes' => $leader,
            'canBulk' => $leader && $group->bulk_invites,
            'followUps' => $group->invite_followups,
            'bulkResult' => $request->session()->get('bulk_result'),
            'newCode' => $code ? [
                'code' => InviteCode::display($code),
                'url' => route('groups.join.show', $code),
                'codeUrl' => route('groups.join.code'),
            ] : null,
            'invitations' => $group->invitations()->with(['issuer:id,name', 'memberships.user:id,name'])->when(! $leader, fn ($query) => $query->where('issued_by', $request->user()->id))->latest('id')->limit(100)->get()
                ->map(fn (GroupInvitation $i) => [
                    'id' => $i->id,
                    'kind' => $i->kind,
                    'email' => $i->email,
                    'role' => GroupMembership::roleLabel($i->role),
                    'uses' => $i->uses,
                    'maxUses' => $i->max_uses,
                    'expires' => $i->expires_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                    'state' => $i->state(),
                    'issuedBy' => $i->issuer?->name,
                    'joined' => $i->memberships->reject(fn (GroupMembership $m) => in_array($m->user_id, $hidden, true))->map(fn (GroupMembership $m) => $m->user->name)->values(),
                ]),
        ]);
    }

    public function store(Request $request, CommunityGroup $group, Invitations $invitations): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeInviter($user, $group);
        abort_unless(config('groups.enabled'), 404);

        $data = $request->validate([
            'kind' => ['required', Rule::in(['email', 'code'])],
            'email' => 'required_if:kind,email|nullable|email|max:255',
            'uses' => 'required_if:kind,code|nullable|integer|min:1|max:50',
            'days' => ['required_if:kind,code', 'nullable', 'integer', Rule::in([1, 7, 14, 30])],
            'role' => ['required', Rule::in(array_keys($this->rolesFor($user)))],
        ]);
        abort_if($group->status === 'archived', 403);
        // A code can be passed to anyone, so it is for leaders. An ordinary member invites one address at a time.
        abort_if($data['kind'] === 'code' && ! $group->mayInvite($user), 403);
        if ($data['kind'] === 'email' && ! $group->mayInvite($user)) {
            $waiting = $group->invitations()->where('issued_by', $user->id)->where('kind', 'email')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->whereColumn('uses', '<', 'max_uses')->count();
            if ($waiting >= Invitations::MEMBER_OPEN) {
                return back()->with('error', __('groups.refused.member_invite_limit'));
            }
            if (Invitations::isMember($group, $data['email'])) {
                return back()->with('success', __('groups.done.invitation_sent', ['email' => $data['email']]));
            }
        }

        if ($data['kind'] === 'email') {
            return $invitations->email($group, $user, $data['email'], $data['role'])
                ? back()->with('success', __('groups.done.invitation_sent', ['email' => $data['email']]))
                : back()->with('error', __('groups.refused.invitation_not_sent'));
        }

        return back()->with('new_code', $invitations->code($group, $user, (int) $data['uses'], (int) $data['days'], $data['role']));
    }

    /** Invites many addresses pasted at once. */
    public function bulk(Request $request, CommunityGroup $group, Invitations $invitations): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeInviter($user, $group);
        abort_unless(config('groups.enabled') && $group->bulk_invites && $group->mayInvite($user), 404);
        abort_if($group->status === 'archived', 403);
        $data = $request->validate(['emails' => 'required|string|max:5000', 'role' => ['required', Rule::in(array_keys($this->rolesFor($user)))]]);

        $emails = Invitations::addressesIn($data['emails']);
        if ($emails === []) {
            return back()->with('error', __('groups.refused.bulk_none'));
        }
        if (count($emails) > Invitations::BULK_AT_ONCE) {
            return back()->with('error', __('groups.refused.bulk_too_many'));
        }
        $today = $group->invitations()->where('kind', 'email')->where('created_at', '>=', now()->subDay())->count();
        if ($today + count($emails) > Invitations::GROUP_PER_DAY) {
            return back()->with('error', __('groups.refused.bulk_day_limit'));
        }

        $result = $invitations->bulk($group, $user, $emails, $data['role']);
        ModerationLog::record('invitations_bulk', $group, $user, null, (string) $result['sent']);

        return back()->with('success', trans_choice('groups.done.bulk_done', $result['sent'], ['count' => $result['sent']]))->with('bulk_result', $result);
    }

    public function destroy(Request $request, CommunityGroup $group, GroupInvitation $invitation): RedirectResponse
    {
        $this->authorizeInviter($request->user(), $group);
        abort_unless($invitation->community_group_id === $group->id, 404);
        // An ordinary member takes back only what they sent.
        abort_unless($group->mayInvite($request->user()) || $invitation->issued_by === $request->user()->id, 403);
        $invitation->update(['revoked_at' => $invitation->revoked_at ?? now()]);

        return back()->with('success', __('groups.done.invitation_withdrawn'));
    }

    private function authorizeInviter(User $user, CommunityGroup $group): void
    {
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless($group->maySendInvitations($user), 403);
    }

    /** @return array<string, string> */
    private function rolesFor(User $user): array
    {
        return $user->hasRole('administrator') ? GroupMembership::roleLabels() : ['member' => GroupMembership::roleLabel('member')];
    }
}
