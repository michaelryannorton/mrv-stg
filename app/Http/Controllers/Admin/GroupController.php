<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\GroupDetails;
use App\Support\Groups\GroupPictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Creating groups and appointing their leaders. Administrators only, while groups are by invitation. */
class GroupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/groups/index', [
            'groups' => CommunityGroup::query()
                ->with(['activeMemberships' => fn ($q) => $q->where('role', 'owner')->with('user:id,name')])
                ->withCount('activeMemberships')
                ->orderBy('name')
                ->get()
                ->map(fn (CommunityGroup $g) => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'slug' => $g->slug,
                    'city' => $g->city,
                    'status' => $g->status,
                    'members' => (int) $g->active_memberships_count,
                    'owner' => $g->activeMemberships->first()?->user->name,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/groups/create', $this->options());
    }

    public function store(Request $request, GroupPictures $pictures): RedirectResponse
    {
        $data = $this->validated($request);
        $group = CommunityGroup::create([...$data, 'created_by' => $request->user()->id]);
        GroupDetails::saveExtras($request, $group, $pictures);

        return redirect()->route('admin.groups.edit', $group->id)->with('success', "Group \"{$group->name}\" created. Appoint its leaders below.");
    }

    public function edit(CommunityGroup $group): Response
    {
        $order = array_flip(GroupMembership::ROLES);

        return Inertia::render('admin/groups/edit', [
            ...$this->options(),
            'group' => GroupDetails::formValues($group),
            'members' => $group->activeMemberships()->with('user:id,name,email')->get()
                ->sortBy(fn (GroupMembership $m) => [$order[$m->role] ?? 9, mb_strtolower($m->user->name)])
                ->map(fn (GroupMembership $m) => ['id' => $m->id, 'name' => $m->user->name, 'email' => $m->user->email, 'role' => $m->role])
                ->values(),
        ]);
    }

    public function update(Request $request, CommunityGroup $group, GroupPictures $pictures): RedirectResponse
    {
        $admissionBefore = $group->admission;
        $group->update($this->validated($request, $group));
        GroupDetails::logAdmission($group, $admissionBefore, $request->user());
        GroupDetails::saveExtras($request, $group, $pictures);

        return redirect()->route('admin.groups.edit', $group->id)->with('success', "Group \"{$group->name}\" saved.");
    }

    /** Appoints a person who already has an account, or changes their role. Invitations bring in new people. */
    public function appoint(Request $request, CommunityGroup $group): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
            'role' => ['required', Rule::in(GroupMembership::ROLES)],
        ]);
        $user = User::where('email', Str::lower($data['email']))->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'No account has that email address. To bring in someone new, invite them from the group\'s page.']);
        }
        $group->appoint($user, $data['role']);
        ModerationLog::record('role', $group, $request->user(), $user->id, GroupMembership::roleLabel($data['role'], 'en'));

        return back()->with('success', "{$user->name} is now ".Str::lower(GroupMembership::roleLabel($data['role'])).'.');
    }

    public function removeMember(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        abort_unless($membership->community_group_id === $group->id, 404);
        $group->end($membership, 'removed');
        ModerationLog::record('removed', $group, $request->user(), $membership->user_id);

        return back()->with('success', "{$membership->user->name} was removed from the group.");
    }

    private function options(): array
    {
        return [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => CommunityGroup::STATUSES,
            'roles' => GroupMembership::roleLabels(),
        ];
    }

    private function validated(Request $request, ?CommunityGroup $group = null): array
    {
        // A blank address is made from the name, before validation, so the uniqueness rule covers it.
        $request->merge(['slug' => Str::slug($request->input('slug') ?: (string) $request->input('name'))]);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'slug' => ['required', 'string', 'max:140', Rule::notIn(CommunityGroup::RESERVED_SLUGS), Rule::unique('community_groups', 'slug')->ignore($group?->id)],
            'status' => ['required', Rule::in(CommunityGroup::STATUSES)],
            ...GroupDetails::rules(),
        ]);

        unset($data['category_ids'], $data['picture']);
        $data['links'] = array_values($data['links'] ?? []);

        return GroupDetails::settleQuestions(GroupDetails::settleAdmission($data, $group));
    }
}
