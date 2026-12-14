<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Groups\Blocks;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use App\Support\Groups\InviteCode;
use App\Support\Groups\MemberAccess;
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
        // Flashed by store(), so it is shown on the next page load only.
        $code = $request->session()->get('new_code');
        $hidden = Blocks::hiddenFrom($request->user());

        return Inertia::render('groups/invitations', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'roles' => $this->rolesFor($request->user()),
            'newCode' => $code ? [
                'code' => InviteCode::display($code),
                'url' => route('groups.join.show', $code),
                'codeUrl' => route('groups.join.code'),
            ] : null,
            'invitations' => $group->invitations()->with(['issuer:id,name', 'memberships.user:id,name'])->latest('id')->limit(100)->get()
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

        if ($data['kind'] === 'email') {
            return $invitations->email($group, $user, $data['email'], $data['role'])
                ? back()->with('success', __('groups.done.invitation_sent', ['email' => $data['email']]))
                : back()->with('error', __('groups.refused.invitation_not_sent'));
        }

        return back()->with('new_code', $invitations->code($group, $user, (int) $data['uses'], (int) $data['days'], $data['role']));
    }

    public function destroy(Request $request, CommunityGroup $group, GroupInvitation $invitation): RedirectResponse
    {
        $this->authorizeInviter($request->user(), $group);
        abort_unless($invitation->community_group_id === $group->id, 404);
        $invitation->update(['revoked_at' => $invitation->revoked_at ?? now()]);

        return back()->with('success', __('groups.done.invitation_withdrawn'));
    }

    private function authorizeInviter(User $user, CommunityGroup $group): void
    {
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless($group->mayInvite($user), 403);
    }

    /** @return array<string, string> */
    private function rolesFor(User $user): array
    {
        return $user->hasRole('administrator') ? GroupMembership::roleLabels() : ['member' => GroupMembership::roleLabel('member')];
    }
}
