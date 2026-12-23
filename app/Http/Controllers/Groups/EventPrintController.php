<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use App\Support\ExternalUrl;
use App\Support\Groups\CheckIns;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pages made to be printed: a flyer to put up, and a sheet to sign where there is no signal. */
class EventPrintController extends Controller
{
    public function flyer(Request $request, CommunityGroup $group, string $uuid): Response
    {
        [$event, $rules] = $this->find($request, $group, $uuid);
        abort_unless($rules->managesEvent($event), 403);
        $hides = (bool) $event->settings?->hide_location;

        return Inertia::render('groups/events/flyer', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'when' => GroupEvents::when($event),
                'place' => $event->location_name_override,
                // Never on paper where the event shows it only to those going; the online link is never printed.
                'address' => $hides ? null : $event->address_override,
                'addressLater' => $hides && filled($event->address_override),
                'description' => $event->description,
                'ages' => $event->settings?->ages,
                'signupUrl' => ExternalUrl::web($event->settings?->signup_url),
                'url' => route('groups.events.show', [$group->slug, $event->uuid]),
                'public' => $event->group_audience === 'public',
            ],
        ]);
    }

    public function sheet(Request $request, CommunityGroup $group, string $uuid): Response
    {
        [$event, $rules] = $this->find($request, $group, $uuid);
        abort_unless($rules->checksIn($event), 403);
        // The sheet is for the room; those taking part online are not at the door.
        $going = $event->responses()->where('answer', 'going')->whereNotIn('user_id', CheckIns::onlineIds($event))->get()->keyBy('user_id');
        $signed = EventQuestions::acceptedBy($event);

        return Inertia::render('groups/events/sign-in-sheet', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => ['uuid' => $event->uuid, 'title' => $event->title, 'when' => GroupEvents::when($event), 'place' => $event->location_name_override],
            'waiver' => $event->settings?->waiver ?: null,
            'doorCode' => $event->settings?->require_code ? $event->settings->check_in_code : null,
            'people' => User::whereIn('id', $going->keys())->get(['id', 'name'])
                ->sortBy(fn (User $user) => mb_strtolower($user->name))
                ->map(fn (User $user) => [
                    'name' => $user->name,
                    'guests' => $going[$user->id]->guests ?? [],
                    'accepted' => $signed === null ? null : in_array($user->id, $signed, true),
                ])->values(),
        ]);
    }

    /** @return array{Event, GroupRules} */
    private function find(Request $request, CommunityGroup $group, string $uuid): array
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless($event->status === 'scheduled', 404);

        return [$event, GroupRules::for($group, $user)];
    }
}
