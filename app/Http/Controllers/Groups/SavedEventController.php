<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\SavedEvent;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Events a member kept in a list of their own. The list is shown to nobody else. */
class SavedEventController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        $ids = SavedEvent::where('user_id', $user->id)->pluck('event_id');

        // What a person may no longer see (they left, it became a draft, it was taken down) drops out of the list.
        $events = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('group')->whereIn('id', $ids)->whereNotNull('community_group_id')
            ->where('status', '!=', 'draft')->orderBy('start_at')->limit(200)->get()
            ->filter(fn (Event $event) => $event->group !== null && $event->group->membershipFor($user) !== null
                && $event->group->visibleTo($user) && EventInvites::sees($event->group, $event, $user));

        return Inertia::render('groups/saved', [
            'events' => $events->map(fn (Event $event) => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'when' => GroupEvents::when($event),
                'group' => $event->group->name,
                'slug' => $event->group->slug,
                'over' => $event->lastMoment()->isPast(),
                'cancelled' => $event->status === 'cancelled',
            ])->values(),
        ]);
    }

    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        SavedEvent::firstOrCreate(['user_id' => $request->user()->id, 'event_id' => $this->find($request, $group, $uuid)->id]);

        return back()->with('success', __('groups.done.event_saved'));
    }

    public function destroy(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        SavedEvent::where('user_id', $request->user()->id)->where('event_id', $this->find($request, $group, $uuid)->id)->delete();

        return back()->with('success', __('groups.done.event_unsaved'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user) && $group->membershipFor($user) !== null, 404);
        $event = $group->events()->where('events.uuid', $uuid)->where('events.status', '!=', 'draft')->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $user), 404);

        return $event;
    }
}
