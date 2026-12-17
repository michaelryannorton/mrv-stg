<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\GrantablePermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

/**
 * Administrator-only: the permissions given to one person on top of their roles (see GrantablePermissions). Administrator
 * accounts are not managed here (404). Each grant and each withdrawal is written to the moderation log with no group.
 */
class UserPermissionController extends Controller
{
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('administrator'), 404);

        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(GrantablePermissions::NAMES)],
        ]);
        $wanted = $data['permissions'] ?? [];
        $held = $user->permissions()->pluck('name')->all();

        DB::transaction(function () use ($request, $user, $wanted, $held) {
            foreach (GrantablePermissions::NAMES as $name) {
                $has = in_array($name, $held, true);
                if (in_array($name, $wanted, true) && ! $has) {
                    $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
                    ModerationLog::record('permission_granted', null, $request->user(), $user->id, $name);
                } elseif (! in_array($name, $wanted, true) && $has) {
                    $user->revokePermissionTo($name);
                    ModerationLog::record('permission_revoked', null, $request->user(), $user->id, $name);
                }
            }
        });

        return back()->with('success', "Saved the group powers of {$user->name}.");
    }
}
