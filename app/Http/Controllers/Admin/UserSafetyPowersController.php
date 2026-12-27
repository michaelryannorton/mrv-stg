<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SafetyLog;
use App\Models\User;
use App\Support\Safety\SafetyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;

/**
 * Administrator-only: who may review held posts (moderation.review) and change the safety settings (moderation.configure),
 * given to one person on top of their roles. Administrator accounts hold both already and are not managed here (404). Each
 * grant and each withdrawal is written to the safety history.
 */
class UserSafetyPowersController extends Controller
{
    public const NAMES = [SafetyAccess::REVIEW, SafetyAccess::CONFIGURE];

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasRole('administrator'), 404);

        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(self::NAMES)],
        ]);
        $wanted = $data['permissions'] ?? [];
        // The settings are of no use without seeing what they do to the queue.
        if (in_array(SafetyAccess::CONFIGURE, $wanted, true) && ! in_array(SafetyAccess::REVIEW, $wanted, true)) {
            $wanted[] = SafetyAccess::REVIEW;
        }
        $held = $user->permissions()->pluck('name')->all();

        DB::transaction(function () use ($request, $user, $wanted, $held) {
            foreach (self::NAMES as $name) {
                $has = in_array($name, $held, true);
                if (in_array($name, $wanted, true) && ! $has) {
                    $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
                    SafetyLog::record('permission_granted', $request->user(), $user, null, $name);
                } elseif (! in_array($name, $wanted, true) && $has) {
                    $user->revokePermissionTo($name);
                    SafetyLog::record('permission_revoked', $request->user(), $user, null, $name);
                }
            }
        });

        return back()->with('success', "Saved what {$user->name} may do with held posts and safety settings.");
    }
}
