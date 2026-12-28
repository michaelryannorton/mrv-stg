<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\Emails\EmailSwitches;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What a person wants emailed from a group: set on the group's page, or from the signed link in a message,
 * which needs no sign-in.
 */
class EventEmailController extends Controller
{
    /** Every request, only the first when none was waiting, or none. */
    public const JOIN_REQUEST_MAIL = ['every', 'first', 'none'];

    public function update(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $membership = $group->membershipFor($user);
        abort_if($membership === null, 403);

        $data = $request->validate([
            'level' => ['sometimes', Rule::in(GroupNotices::LEVELS)],
            'announcements' => 'sometimes|boolean',
            'new_events' => 'sometimes|boolean',
            'replies' => 'sometimes|boolean',
            'join_requests' => ['sometimes', Rule::in(self::JOIN_REQUEST_MAIL)],
        ]);
        // Only the owner and co-organizers are mailed about requests to join, so only they have a choice about it.
        abort_if(isset($data['join_requests']) && ! in_array($membership->role, GroupMembership::LEADERS, true), 403);
        $membership->update(array_filter([
            'join_request_mail' => $data['join_requests'] ?? null,
            'event_email' => $data['level'] ?? null,
            'announcement_email' => $data['announcements'] ?? null,
            'new_event_email' => $data['new_events'] ?? null,
            'reply_email' => $data['replies'] ?? null,
        ], fn ($value) => $value !== null));

        return back()->with('success', __('groups.done.email_saved'));
    }

    /** The signed link. It names the group and the choice, and nothing about the person. */
    public function show(GroupMembership $membership): Response
    {
        return Inertia::render('groups/email', [
            'group' => $membership->group->name,
            'level' => $membership->event_email,
            'announcements' => $membership->announcement_email,
            'newEvents' => $membership->new_event_email,
            'replies' => $membership->reply_email,
            'emailsOff' => EmailSwitches::off(),
            'everyGroupOff' => $membership->user->profile?->event_email === false,
            'action' => URL::signedRoute('groups.unsubscribe.update', ['membership' => $membership->id], absolute: false),
        ]);
    }

    public function save(Request $request, GroupMembership $membership): RedirectResponse
    {
        $data = $request->validate([
            'level' => ['required', Rule::in(GroupNotices::LEVELS)],
            'announcements' => 'required|boolean',
            'new_events' => 'sometimes|boolean',
            'replies' => 'sometimes|boolean',
            'every_group_off' => 'boolean',
        ]);
        $membership->update([
            'event_email' => $data['level'],
            'announcement_email' => $data['announcements'],
            ...isset($data['new_events']) ? ['new_event_email' => $data['new_events']] : [],
            ...isset($data['replies']) ? ['reply_email' => $data['replies']] : [],
        ]);
        UserProfile::updateOrCreate(['user_id' => $membership->user_id], ['event_email' => ! ($data['every_group_off'] ?? false)]);

        return back()->with('success', __('groups.done.email_saved'));
    }

    /** For a person who is not a member of the group that wrote: one choice, for all groups. */
    public function showAccount(User $user): Response
    {
        return Inertia::render('groups/email-all', [
            'off' => $user->profile?->event_email === false,
            'action' => URL::signedRoute('groups.unsubscribe.answers.update', ['user' => $user->id], absolute: false),
        ]);
    }

    public function saveAccount(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['off' => 'required|boolean']);
        UserProfile::updateOrCreate(['user_id' => $user->id], ['event_email' => ! $data['off']]);

        return back()->with('success', __('groups.done.email_saved'));
    }
}
