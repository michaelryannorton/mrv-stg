<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\Channel;
use App\Models\CommunityGroup;
use App\Models\CuratorAssignment;
use App\Models\GroupMembership;
use App\Models\Market;
use App\Models\MarketAssignment;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Support\Account\AccountRemoval;
use App\Support\Account\Suspension;
use App\Support\Collections\CollectionGrants;
use App\Support\Collections\Collections;
use App\Support\Groups\GrantablePermissions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Administrator-only user invitations (Phase 2 slice 1c-i; the whole /admin group requires the
 * administrator role). Only the editor, curator, artist and market manager roles can be invited, alone or together, so no one but the
 * existing administrator(s) can ever send an invitation. An account with none of them is a community member (the
 * `resident` role, which means no site role). Administrator accounts are not managed here: the page lists them read-only.
 */
class UserController extends Controller
{
    public const INVITABLE_ROLES = ['editor', 'curator', 'artist', 'market_manager', 'organization_manager'];

    /** Minimum seconds between two invitation emails to the same person. */
    private const RESEND_THROTTLE = 60;

    public function index(): Response
    {
        $users = User::query()
            ->with(['roles:id,name', 'curatedChannels:channels.id,channels.name', 'marketAssignments' => fn ($q) => $q->active()->with('market:id,name'), 'organizationAssignments' => fn ($q) => $q->active()->with('organization:id,name')])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => $this->row($user));

        return Inertia::render('admin/users/index', ['users' => $users]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/create', [
            'roles' => self::INVITABLE_ROLES,
            'collection_options' => CollectionGrants::options(),
            'artists' => $this->artistChoices(),
            'markets' => Market::orderBy('name')->get(['id', 'name', 'city']),
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in(self::INVITABLE_ROLES)],
            'collections' => ['nullable', 'array'],
            'collections.*' => ['string', 'distinct', Rule::in(Collections::keys())],
            'artist_id' => $this->artistRule($request),
            'market_ids' => $this->marketRule($request),
            'market_ids.*' => ['integer', 'distinct', Rule::exists('markets', 'id')],
            'organization_ids' => $this->organizationRule($request),
            'organization_ids.*' => ['integer', 'distinct', Rule::exists('organizations', 'id')],
        ]);
        $roles = $this->rolesFrom($data);

        $existing = User::where('email', $data['email'])->first();
        if ($existing) {
            throw ValidationException::withMessages([
                'email' => [$existing->isPending()
                    ? 'This person already has a pending invitation. Use Resend on the Users page.'
                    : 'An account with this email already exists.'],
            ]);
        }

        // Account, role, token and email are one unit: if the email cannot be sent (for example
        // while Postmark has not approved the recipient's domain), nothing is kept.
        try {
            $user = DB::transaction(function () use ($data, $roles, $request) {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make(Str::random(64)),
                ]);
                $user->forceFill(['invited_at' => now(), 'invited_by_user_id' => $request->user()->id])->save();
                $user->assignRole($roles);
                CollectionGrants::sync($user, $data['collections'] ?? [], $request->user());
                $this->tieArtist($user, $roles, $data);
                $this->assignMarkets($user, $roles, $data, $request->user());
                $this->assignOrganizations($user, $roles, $data, $request->user());

                $this->sendInvitation($user, $request->user(), $roles, array_map(fn (string $k) => Collections::get($k)->label, CollectionGrants::granted($user)));

                return $user;
            });
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', $this->sendFailureMessage($e, 'No account was created.'));
        }

        return redirect()->route('admin.users.index')->with('success', "Invitation sent to {$user->email}.");
    }

    public function edit(User $user): Response
    {
        abort_if($this->isAdministrator($user), 404);

        $user->load(['roles:id,name', 'invitedBy:id,name']);

        $assignments = $user->curatorAssignments()->with('channel:id,name,status')->get();
        $activeChannelIds = $assignments->where('status', 'active')->pluck('channel_id');

        return Inertia::render('admin/users/edit', [
            'user' => [
                ...$this->row($user),
                'invited_by' => $user->invitedBy?->name,
                'suspension' => $user->isSuspended() ? [
                    'since' => $user->suspended_at->copy()->setTimezone('America/Los_Angeles')->format('M j, Y g:i A').' Pacific',
                    'by' => User::find($user->suspended_by)?->name,
                    'reason' => $user->suspended_reason,
                ] : null,
            ],
            'roles' => self::INVITABLE_ROLES,
            'collection_options' => CollectionGrants::options(),
            'collections_granted' => CollectionGrants::granted($user),
            'safety_powers' => array_values(array_intersect(UserSafetyPowersController::NAMES, $user->permissions()->pluck('name')->all())),
            'group_powers' => [
                'granted' => array_values(array_intersect(GrantablePermissions::NAMES, $user->permissions()->pluck('name')->all())),
                'leads' => GroupMembership::query()->with('group:id,name,slug')->where('user_id', $user->id)->where('status', 'active')
                    ->whereIn('role', GroupMembership::LEADERS)->get()
                    ->map(fn (GroupMembership $m) => ['name' => $m->group->name, 'role' => GroupMembership::roleLabel($m->role, 'en')])
                    ->sortBy('name')->values(),
            ],
            'markets' => $user->marketAssignments()->active()->with('market:id,name,city')->get()
                ->map(fn (MarketAssignment $a) => ['market_id' => $a->market_id, 'name' => $a->market->name, 'city' => $a->market->city])
                ->sortBy('name')->values(),
            'available_markets' => Market::whereNotIn('id', $user->marketAssignments()->active()->pluck('market_id'))
                ->orderBy('name')->get(['id', 'name', 'city']),
            'organizations' => $user->organizationAssignments()->active()->with('organization:id,name')->get()
                ->map(fn (OrganizationAssignment $a) => ['organization_id' => $a->organization_id, 'name' => $a->organization->name])
                ->sortBy('name')->values(),
            'available_organizations' => Organization::whereNotIn('id', $user->organizationAssignments()->active()->pluck('organization_id'))
                ->orderBy('name')->get(['id', 'name']),
            'artists' => $this->artistChoices($user),
            'artist_id' => Artist::where('user_id', $user->id)->value('id'),
            'assignments' => $assignments->map(fn (CuratorAssignment $a) => [
                'channel_id' => $a->channel_id,
                'channel_name' => $a->channel->name,
                'channel_status' => $a->channel->status,
                'role' => $a->role,
                'status' => $a->status,
                'started_at' => $a->started_at?->toIso8601String(),
                'ended_at' => $a->ended_at?->toIso8601String(),
            ])->values(),
            'available_channels' => Channel::query()->where('status', '!=', 'archived')->whereNotIn('id', $activeChannelIds)->orderBy('name')->get(['id', 'name']),
            'assignment_roles' => CuratorAssignment::ROLES,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($this->isAdministrator($user), 404);

        $data = $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'distinct', Rule::in(self::INVITABLE_ROLES)],
            'artist_id' => $this->artistRule($request, $user),
        ]);
        $roles = $this->rolesFrom($data);

        DB::transaction(function () use ($user, $roles, $data) {
            $user->syncRoles($roles);
            CollectionGrants::alignRole($user);
            $this->tieArtist($user, $roles, $data);
            // Without the role an assignment reaches nothing, so it is ended rather than left to come back by surprise.
            if (! in_array('market_manager', $roles, true)) {
                MarketAssignment::where('user_id', $user->id)->active()->update(['status' => 'ended', 'ended_at' => now()]);
            }
            if (! in_array('organization_manager', $roles, true)) {
                OrganizationAssignment::where('user_id', $user->id)->active()->update(['status' => 'ended', 'ended_at' => now()]);
            }
        });

        return redirect()->route('admin.users.index')->with('success', "{$user->name} is now ".$this->describe($roles).'.');
    }

    public function resend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isPending(), 422, 'Only a pending invitation can be resent.');

        if ($user->invited_at->gt(now()->subSeconds(self::RESEND_THROTTLE))) {
            return back()->with('error', 'An invitation was sent a moment ago. Wait a minute before resending.');
        }

        try {
            $this->sendInvitation($user, $request->user(), $user->roles->pluck('name')->reject(fn ($n) => $n === 'collection_editor')->values()->all() ?: ['curator'], array_map(fn (string $k) => Collections::get($k)->label, CollectionGrants::granted($user)));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', $this->sendFailureMessage($e, 'The invitation was not sent.'));
        }

        $user->forceFill(['invited_at' => now(), 'invited_by_user_id' => $request->user()->id])->save();

        return back()->with('success', "Invitation resent to {$user->email}.");
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless($user->isPending(), 422, 'Only a pending invitation can be revoked.');

        DB::transaction(function () use ($user) {
            Password::broker('invitations')->deleteToken($user);
            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('success', "Invitation for {$user->email} revoked.");
    }

    /**
     * Removes an accepted account: its assignments, group memberships and profile go with it, its roles are cleared,
     * its sessions are deleted so it is logged out everywhere, and the user row is deleted. What it did stays:
     * its picks remain in their channels with no author recorded, and events it clipped or
     * submissions it reviewed keep their data with no author. A pending invitation is revoked
     * instead (destroy), and administrator accounts are never removed here.
     */
    public function remove(User $user, AccountRemoval $removal): RedirectResponse
    {
        abort_if($this->isAdministrator($user), 404);
        abort_if($user->isPending(), 422, 'This person has not accepted yet. Revoke the invitation instead.');

        $owned = CommunityGroup::whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('role', 'owner')->where('status', 'active'))
            ->orderBy('name')->pluck('name');
        $removal->remove($user);

        $note = $owned->isEmpty() ? '' : ' '.$owned->implode(', ').' now '.($owned->count() === 1 ? 'has' : 'have').' no owner: appoint one under Manage groups.';

        return redirect()->route('admin.users.index')->with('success', "{$user->name} was removed.{$note}");
    }

    /** Stops an account from being used, keeping everything of it. */
    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_unless(Suspension::allows($user), 404);
        $data = $request->validate(['reason' => 'nullable|string|max:200']);
        Suspension::suspend($user, $request->user(), $data['reason'] ?? null);

        return back()->with('success', "{$user->name} is suspended and signed out.");
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isSuspended(), 404);
        Suspension::lift($user, $request->user());

        return back()->with('success', "{$user->name} can sign in again.");
    }

    /** An artist account is tied to one artist page that has no other account. */
    private function artistRule(Request $request, ?User $user = null): array
    {
        return in_array('artist', (array) $request->input('roles'), true)
            ? ['required', 'integer', Rule::exists('artists', 'id')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user?->id))]
            : ['exclude'];
    }

    /**
     * The roles to give: the ticked ones in their fixed order, or community member when none is ticked.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function rolesFrom(array $data): array
    {
        $ticked = array_values(array_filter(self::INVITABLE_ROLES, fn (string $role) => in_array($role, $data['roles'] ?? [], true)));

        return $ticked ?: ['resident'];
    }

    /** @param  list<string>  $roles */
    private function describe(array $roles): string
    {
        $names = array_map(function (string $role) {
            $name = str_replace('_', ' ', $role);

            return $role === 'resident' ? 'a community member' : (preg_match('/^[aeiou]/', $name) ? 'an ' : 'a ').$name;
        }, $roles);

        return count($names) > 1 ? implode(', ', array_slice($names, 0, -1)).' and '.end($names) : $names[0];
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $data
     */
    private function tieArtist(User $user, array $roles, array $data): void
    {
        Artist::where('user_id', $user->id)->update(['user_id' => null]);

        if (in_array('artist', $roles, true)) {
            Artist::whereKey($data['artist_id'])->update(['user_id' => $user->id]);
        }
    }

    /** At least one market when Market manager is ticked; otherwise the field is not read. */
    private function marketRule(Request $request): array
    {
        return in_array('market_manager', (array) $request->input('roles'), true) ? ['required', 'array', 'min:1'] : ['exclude'];
    }

    /** At least one organization when Organization manager is ticked; otherwise the field is not read. */
    private function organizationRule(Request $request): array
    {
        return in_array('organization_manager', (array) $request->input('roles'), true) ? ['required', 'array', 'min:1'] : ['exclude'];
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $data
     */
    private function assignOrganizations(User $user, array $roles, array $data, User $by): void
    {
        if (! in_array('organization_manager', $roles, true)) {
            return;
        }

        foreach ($data['organization_ids'] ?? [] as $organizationId) {
            OrganizationAssignment::updateOrCreate(
                ['organization_id' => $organizationId, 'user_id' => $user->id],
                ['status' => 'active', 'started_at' => now(), 'ended_at' => null, 'assigned_by_user_id' => $by->id],
            );
        }
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $data
     */
    private function assignMarkets(User $user, array $roles, array $data, User $by): void
    {
        if (! in_array('market_manager', $roles, true)) {
            return;
        }

        foreach ($data['market_ids'] ?? [] as $marketId) {
            MarketAssignment::updateOrCreate(
                ['market_id' => $marketId, 'user_id' => $user->id],
                ['status' => 'active', 'started_at' => now(), 'ended_at' => null, 'assigned_by_user_id' => $by->id],
            );
        }
    }

    /** @return Collection<int, Artist> the artist pages an account can be tied to */
    private function artistChoices(?User $user = null): Collection
    {
        return Artist::whereNull('user_id')->orWhere('user_id', $user?->id)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $collections  the names of the collections the person is invited to work on
     */
    private function sendInvitation(User $user, User $inviter, array $roles, array $collections = []): void
    {
        $token = Password::broker('invitations')->createToken($user);

        $user->notify(new UserInvitation($token, $inviter->name, $roles, $collections));
    }

    private function sendFailureMessage(Throwable $e, string $outcome): string
    {
        return 'The invitation email could not be sent. '.$outcome.' Reason: '.Str::limit($e->getMessage(), 200);
    }

    private function isAdministrator(User $user): bool
    {
        return $user->hasRole('administrator');
    }

    private function row(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('name')->values(),
            'status' => $user->isPending() ? 'invited' : ($user->isSuspended() ? 'suspended' : 'active'),
            'channels' => $user->relationLoaded('curatedChannels') ? $user->curatedChannels->pluck('name')->values() : [],
            'markets' => $user->relationLoaded('marketAssignments') ? $user->marketAssignments->map(fn (MarketAssignment $a) => $a->market->name)->sort()->values() : [],
            'organizations' => $user->relationLoaded('organizationAssignments') ? $user->organizationAssignments->map(fn (OrganizationAssignment $a) => $a->organization->name)->sort()->values() : [],
            'invited_at' => $user->invited_at?->toIso8601String(),
            'editable' => ! $this->isAdministrator($user),
            'asked_to_delete' => $user->deletion_requested_at !== null,
        ];
    }
}
