<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Support\Groups\EventInvites;
use App\Support\Groups\Feedback;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Writing, withdrawing and removing feedback on a past event. */
class EventFeedbackController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(Feedback::mayGive($group, $event, $request->user()), 403);
        $data = $request->validate([
            'rating' => 'nullable|required_without:comment|integer|between:1,5',
            'comment' => 'nullable|string|max:2000',
            'anonymous' => 'boolean',
        ], ['rating.required_without' => __('groups.refused.feedback_empty')]);

        $saved = Feedback::give(
            $event,
            $request->user(),
            isset($data['rating']) ? (int) $data['rating'] : null,
            $data['comment'] ?? null,
            (bool) ($data['anonymous'] ?? false),
        );

        return $saved
            ? back()->with('success', __('groups.done.feedback_saved'))
            : back()->with('error', __('groups.refused.feedback_removed'));
    }

    /** The writer takes back their own. One a leader removed stays, so it cannot be written again. */
    public function destroy(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        EventFeedback::where('event_id', $event->id)->where('user_id', $request->user()->id)->whereNull('removed_at')->delete();

        return back()->with('success', __('groups.done.feedback_withdrawn'));
    }

    public function remove(Request $request, CommunityGroup $group, string $uuid, string $feedback): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->managesEvent($event), 403);
        EventFeedback::where('event_id', $event->id)->where('uuid', $feedback)->whereNull('removed_at')->firstOrFail()
            ->update(['removed_at' => now()]);

        return back()->with('success', __('groups.done.feedback_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event) || EventInvites::sees($group, $event, $user), 404);

        return $event;
    }
}
