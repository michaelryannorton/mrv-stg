<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMessage;
use App\Models\ModerationLog;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Writing and taking down the messages a group's leaders send. */
class GroupMessageController extends Controller
{
    public function create(Request $request, CommunityGroup $group, ?string $uuid = null): Response|RedirectResponse
    {
        $event = $this->authorizeSender($request, $group, $uuid);
        if ($group->messages_paused_at !== null) {
            return redirect()->route('groups.show', $group->slug)->with('error', __('groups.refused.messages_paused'));
        }

        return Inertia::render('groups/messages/form', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => $event ? ['uuid' => $event->uuid, 'title' => $event->title] : null,
            'recipients' => count(GroupMessages::recipients($group, $event, $request->user())),
            // Offered for an announcement only: a message about an event goes at once, to people who are about to go.
            'mayPutOff' => $event === null,
            'putOff' => ['from' => now(GroupEvents::ZONE)->addMinutes(GroupMessages::SCHEDULE_FROM_MINUTES)->format('Y-m-d\TH:i'), 'to' => now(GroupEvents::ZONE)->addDays(GroupMessages::SCHEDULE_TO_DAYS)->format('Y-m-d\TH:i')],
        ]);
    }

    public function store(Request $request, CommunityGroup $group, ?string $uuid = null): RedirectResponse
    {
        $event = $this->authorizeSender($request, $group, $uuid);
        $data = $request->validate($event === null ? [...GroupMessages::rules(), 'send_at' => 'nullable|date_format:Y-m-d\TH:i'] : GroupMessages::rules());
        if ($group->messages_paused_at !== null) {
            throw ValidationException::withMessages(['body' => __('groups.refused.messages_paused')]);
        }
        $at = $event === null ? GroupMessages::sendTime($data['send_at'] ?? null) : null;

        if (GroupMessages::send($group, $request->user(), $event, $data, $at) === null) {
            $when = GroupMessages::nextAllowed($group, $event)?->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('MMMM D, h:mm A');
            throw ValidationException::withMessages([
                'body' => __($event ? 'groups.refused.messaged_event' : 'groups.refused.announced', ['when' => $when]),
            ]);
        }
        ModerationLog::record($at === null ? 'message_sent' : 'message_scheduled', $group, $request->user(), null, $data['subject']);

        $to = $event ? route('groups.events.show', [$group->slug, $event->uuid]) : route('groups.show', $group->slug);

        return redirect($to)->with('success', $at === null
            ? __('groups.done.message_sent')
            : __('groups.done.message_scheduled', ['when' => $at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('dddd, MMMM D, h:mm A')]));
    }

    public function destroy(Request $request, CommunityGroup $group, GroupMessage $message): RedirectResponse
    {
        abort_unless($message->community_group_id === $group->id && $message->removed_at === null, 404);
        abort_unless(MemberAccess::maySeeGroups($request->user()) && $group->visibleTo($request->user()), 404);
        // The group's senders take down any of them, and a host what was said about their own event.
        $rules = GroupRules::for($group, $request->user());
        $event = $message->event_id ? $group->events()->find($message->event_id) : null;
        abort_unless($rules->sendsMessages() || ($event !== null && $rules->messagesEvent($event)), 403);
        $waiting = GroupMessages::isWaiting($message);
        GroupMessages::remove($message);
        ModerationLog::record($waiting ? 'message_cancelled' : 'message_removed', $group, $request->user(), $message->author_id, $message->subject);

        return back()->with('success', __($waiting ? 'groups.done.message_cancelled' : 'groups.done.message_removed'));
    }

    private function authorizeSender(Request $request, CommunityGroup $group, ?string $uuid): ?Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $rules = GroupRules::for($group, $user);
        if ($uuid === null) {
            abort_unless($rules->sendsMessages(), 403);

            return null;
        }

        // Looked up through the group, so one group's address never reaches another's event.
        $event = $group->events()->where('uuid', $uuid)->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $request->user()), 404);
        abort_unless($rules->messagesEvent($event), 403);
        abort_unless(GroupMessages::takesMessages($event), 404);

        return $event;
    }
}
