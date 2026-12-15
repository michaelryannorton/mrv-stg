<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administrator-only: which organizations an organization manager looks after. Administrator accounts are not managed here (404), and
 * only a person who holds the organization manager role can be given an organization. Ending an assignment keeps the row, so
 * assigning the same person again reactivates it.
 */
class UserOrganizationController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        $this->requireManager($user);

        $data = $request->validate(['organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')]]);
        $organization = Organization::findOrFail($data['organization_id']);

        $assignment = OrganizationAssignment::firstOrNew(['organization_id' => $organization->id, 'user_id' => $user->id]);
        if (! $assignment->exists || $assignment->status === 'ended') {
            $assignment->started_at = now();
        }
        $assignment->fill(['status' => 'active', 'ended_at' => null, 'assigned_by_user_id' => $request->user()->id])->save();

        return back()->with('success', "{$user->name} now looks after \"{$organization->name}\".");
    }

    public function destroy(User $user, Organization $organization): RedirectResponse
    {
        $this->requireManager($user);

        $assignment = OrganizationAssignment::where('user_id', $user->id)->where('organization_id', $organization->id)->active()->firstOrFail();
        $assignment->update(['status' => 'ended', 'ended_at' => now()]);

        return back()->with('success', "{$user->name} no longer looks after \"{$organization->name}\".");
    }

    private function requireManager(User $user): void
    {
        abort_if($user->hasRole('administrator'), 404);
        abort_unless($user->hasRole('organization_manager'), 422, 'Only an organization manager can be given an organization.');
    }
}
