<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireGroupTerms;
use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventHost;
use App\Models\EventInvite;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\SavedEvent;
use App\Models\User;
use App\Models\Venue;
use App\Support\ExternalUrl;
use App\Support\Groups\AttendanceNotes;
use App\Support\Groups\Blocks;
use App\Support\Groups\CheckIns;
use App\Support\Groups\Conversations;
use App\Support\Groups\EventDetails;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventInvites;
use App\Support\Groups\EventPictures;
use App\Support\Groups\EventResponses;
use App\Support\Groups\EventTemplates;
use App\Support\Groups\Feedback;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\OutdoorWeather;
use App\Support\Groups\Photos;
use App\Support\Groups\PinnedEvents;
use App\Support\Groups\Polls;
use App\Support\Groups\PublicGroupEvent;
use App\Support\Groups\RepeatingEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A group's events: members read them; the owner and co-organizers schedule, change, cancel and restore them. Events
 * are looked up through the group, so one group's address never opens another's event.
 */
class GroupEventController extends Controller
{
    /**
     * A member who may see the event gets their screen; anyone else gets the public page of a public event. The
     * group is looked up here, not by the route, so that a signed-out visitor cannot tell a hidden group from none.
     */
    public function show(Request $request, string $group, string $uuid): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);
        $group = CommunityGroup::where('slug', $group)->firstOrFail();
        $member = $user !== null && $group->visibleTo($user);
        $preview = $member && $request->query('view') === 'public';

        if (! $member || $preview) {
            $event = PublicGroupEvent::find($group, $uuid, $preview);
            abort_if($event === null, 404);

            return app(PublicEventController::class)->page($request, $group, $event, $preview);
        }

        if ($away = RequireGroupTerms::turnAway($request)) {
            return $away;
        }
        $event = $this->find($group, $uuid);
        $rules = GroupRules::for($group, $user);
        $manages = $rules->managesEvent($event);
        $invitation = EventHosts::invitation($event, $user);
        abort_unless($manages || EventInvites::sees($group, $event, $user), 404);
        abort_if($event->status === 'draft' && ! $manages && $invitation === null, 404);
        $hidden = Blocks::hiddenFrom($user);
        $staff = EventHosts::for($event)->with('user:id,name')->orderBy('role')->orderBy('id')->get();
        $assigns = $rules->schedulesEvents();
        $rsvp = EventResponses::view($group, $event, $user);
        $hides = (bool) $event->settings?->hide_location;
        $told = $rules->knowsPlace($event, $rsvp['mine']);
        $signup = ExternalUrl::web($event->settings?->signup_url);

        return Inertia::render('groups/events/show', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'publicUrl' => $event->group_audience === 'public' ? route('groups.events.show', [$group->slug, $event->uuid, 'view' => 'public']) : null,
            'event' => [
                ...GroupEvents::card($event),
                'description' => $event->description,
                'descriptionNodes' => GroupEvents::descriptionNodes($event),
                'address' => $told ? $event->address_override : null,
                // Through the site, which records that the person opened it.
                'joinUrl' => $told && ExternalUrl::web($event->join_url) !== null && $event->status === 'scheduled'
                    ? route('groups.events.join', [$group->slug, $event->uuid])
                    : null,
                'joinSite' => $told ? (parse_url((string) ExternalUrl::web($event->join_url), PHP_URL_HOST) ?: null) : null,
                'signupUrl' => $event->status === 'scheduled' ? $signup : null,
                'signupSite' => $signup ? (parse_url($signup, PHP_URL_HOST) ?: null) : null,
                'locationHidden' => $hides && ($event->address_override !== null || $event->join_url !== null),
                'locationTold' => $told,
                'public' => $event->group_audience === 'public',
                'takenDown' => $event->editorial_status === 'rejected',
            ],
            'picture' => EventPictures::sources($event->settings),
            'details' => [
                'access' => EventDetails::accessOf($event),
                'ages' => $event->settings?->ages,
                'photos' => (bool) $event->settings?->photos,
                'topics' => $event->categories()->orderBy('name')->pluck('name'),
                // The venue record's own contacts, which are public.
                'venue' => ($venue = $event->settings?->venue_id ? Venue::find($event->settings->venue_id) : null)
                    ? ['website' => ExternalUrl::web($venue->website_url), 'phone' => $venue->phone]
                    : null,
                // Where a typed address was found (groups:locate-events); told only to those who are told the address.
                'point' => $told && $event->latitude !== null && $event->longitude !== null ? [(float) $event->latitude, (float) $event->longitude] : null,
                'inPerson' => filled($event->location_name_override) || filled($event->address_override),
                'online' => filled($event->join_url),
            ],
            'canReport' => $event->created_by_user_id !== $user->id,
            // Whether this member has kept the event in their own list; null for someone who is not a member.
            'saved' => $group->membershipFor($user) !== null && $event->status !== 'draft' ? SavedEvent::where('user_id', $user->id)->where('event_id', $event->id)->exists() : null,
            'calendarUrl' => $event->status === 'scheduled' && $event->start_at->isFuture()
                ? route('groups.events.calendar', [$group->slug, $event->uuid])
                : null,
            'canManage' => $manages,
            'attendanceNote' => AttendanceNotes::panel($group, $event, $user),
            'canDuplicate' => $rules->createsEvents(),
            'pin' => ['pinned' => $event->settings?->pinned_at !== null, 'can' => PinnedEvents::mayPin($group, $event, $user)],
            'canPostpone' => $manages && $event->status === 'scheduled' && $event->lastMoment()->isFuture(),
            'canSaveTemplate' => $rules->schedulesEvents(),
            'canEndSeries' => $rules->changesSeries($event),
            'hosts' => $staff->where('role', 'host')->where('status', 'accepted')
                ->reject(fn (EventHost $row) => in_array($row->user_id, $hidden, true))->map(fn (EventHost $row) => $row->user->name)->values(),
            // The person's own part, so that they can answer a request or step down.
            'myPart' => ($mine = $staff->firstWhere('user_id', $user->id)) ? ['id' => $mine->id, 'role' => $mine->role, 'status' => $mine->status] : null,
            'staff' => $assigns ? [
                'rows' => $staff->map(fn (EventHost $row) => [
                    'id' => $row->id, 'name' => $row->user->name, 'role' => $row->role, 'status' => $row->status,
                    'everyDate' => $row->group_series_id !== null,
                ])->values(),
                'members' => $group->activeMemberships()->with('user:id,name')->get()
                    ->sortBy(fn (GroupMembership $m) => mb_strtolower($m->user->name))
                    ->map(fn (GroupMembership $m) => ['id' => $m->id, 'name' => $m->user->name])->values(),
            ] : null,
            // Who came, for those who run the event: it stays after check-in has closed.
            'attended' => $manages && $event->start_at->isPast()
                ? EventCheckin::where('event_id', $event->id)->with('user:id,name')->get()->map(fn (EventCheckin $row) => $row->user->name)
                    ->merge(User::whereIn('id', CheckIns::onlineAttended($event))->pluck('name'))->sort()->values()
                : null,
            'checkInUrl' => $rules->checksIn($event) && CheckIns::isOpen($event)
                ? route('groups.events.check-in.show', [$group->slug, $event->uuid])
                : null,
            'series' => $event->series === null ? null : [
                'frequency' => $event->series->frequency,
                'until' => $event->series->until?->isoFormat('LL'),
                'ended' => $event->series->ended_at !== null,
                'others' => EventInvites::visible($group->events(), $group, $user)->where('group_series_id', $event->group_series_id)->where('events.id', '!=', $event->id)
                    ->when(! $manages, fn ($query) => $query->where('events.status', '!=', 'draft'))
                    ->upcoming()->orderBy('start_at')->limit(6)->get()
                    ->map(fn (Event $other) => ['uuid' => $other->uuid, 'when' => GroupEvents::when($other), 'cancelled' => $other->status === 'cancelled']),
            ],
            'rsvp' => $rsvp,
            'inviteOnly' => (bool) $event->settings?->invite_only,
            'invites' => $this->invites($group, $event, $rules, $user, $hidden),
            'messages' => GroupMessages::view($group, $event, $user),
            // Null where there is no conversation: a draft has none.
            'conversation' => Conversations::maySee($group, $event, $user) ? [
                'topics' => Conversations::cards($group, Conversations::topics($group, $event, $user)->limit(50)->get(), $user),
                'canPost' => Conversations::mayStart($group, $event, $user) && Conversations::pausedNote($group, $user) === null,
                'options' => Conversations::options($group, $event, $user),
                'pausedNote' => Conversations::mayStart($group, $event, $user) ? Conversations::pausedNote($group, $user) : null,
            ] : null,
            'album' => Conversations::maySee($group, $event, $user) ? $this->album($group, $event, $user) : null,
            'weather' => OutdoorWeather::forEvent($event),
            'feedback' => Feedback::view($group, $event, $user),
            'printUrls' => [
                'flyer' => $manages && $event->status === 'scheduled' ? route('groups.events.flyer', [$group->slug, $event->uuid]) : null,
                'sheet' => $rules->checksIn($event) && $event->status === 'scheduled' ? route('groups.events.sheet', [$group->slug, $event->uuid]) : null,
                'export' => $manages ? route('groups.events.export', [$group->slug, $event->uuid]) : null,
            ],
            'messageUrl' => $rules->messagesEvent($event) && GroupMessages::takesMessages($event)
                ? route('groups.events.messages.create', [$group->slug, $event->uuid])
                : null,
            'followUpUrl' => $rules->messagesEvent($event) && GroupMessages::takesFollowUp($event)
                ? route('groups.events.follow-up.create', [$group->slug, $event->uuid])
                : null,
            'reportCategories' => Report::categoryLabels(),
        ]);
    }

    /**
     * Who has been asked and who could be, for those who may ask. A host is offered names only where the group lets
     * them see its members.
     *
     * @param  list<int>  $hidden  people blocked either way
     * @return array<string, mixed>|null
     */
    private function invites(CommunityGroup $group, Event $event, GroupRules $rules, User $user, array $hidden): ?array
    {
        if (! $rules->managesEvent($event) || ! ($rules->editsSettings() || $group->showsMembersTo($user))
            || $event->status !== 'scheduled' || ! $event->start_at->isFuture()) {
            return null;
        }
        $rows = EventInvites::for($event)->with('user:id,name')->orderBy('id')->get();
        $asked = $rows->pluck('user_id')->push($user->id)->concat($hidden)->all();

        return [
            'rows' => $rows->map(fn (EventInvite $row) => [
                'id' => $row->id, 'name' => $row->user->name, 'everyDate' => $row->group_series_id !== null,
                'removable' => $row->group_series_id === null || $rules->changesSeries($event),
            ])->values(),
            'members' => $group->activeMemberships()->with('user:id,name')->get()
                ->reject(fn (GroupMembership $m) => in_array($m->user_id, $asked, true))
                ->sortBy(fn (GroupMembership $m) => mb_strtolower($m->user->name))
                ->map(fn (GroupMembership $m) => ['id' => $m->id, 'name' => $m->user->name])->values(),
            'canAskToEveryDate' => $event->group_series_id !== null && $rules->changesSeries($event),
        ];
    }

    /** A new event, empty or started from one of the group's own (?from=). */
    public function create(Request $request, CommunityGroup $group): Response
    {
        $rules = $this->authorizeCreator($request, $group);
        $from = $request->string('from')->toString() === '' ? null : $this->find($group, $request->string('from')->toString());
        abort_if($from && ! $rules->managesEvent($from) && ($from->status === 'draft' || ! EventInvites::sees($group, $from, $request->user())), 404);
        $copy = $from ? GroupEvents::formValues($from) : null;
        if ($from && ! $rules->knowsPlace($from, $from->responses()->where('user_id', $request->user()->id)->value('answer'))) {
            $copy = [...$copy, 'address' => '', 'join_url' => ''];
        }
        if ($copy === null && $request->filled('template')) {
            abort_unless($rules->schedulesEvents(), 403);
            $copy = EventTemplates::values($group, $request->integer('template'));
        }

        // From a date poll: its title and the chosen day.
        $date = null;
        if ($copy === null && $request->filled('poll')) {
            $copy = Polls::asEvent($group, $request->integer('poll'), $request->user());
            abort_if($copy === null, 404);
            $date = $copy['date'];
        }

        return $this->form($group, $rules, null, $copy, $date);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $rules = $this->authorizeCreator($request, $group);
        $data = $request->validate(GroupEvents::rules($group, null, $rules->schedulesEvents()), GroupEvents::messages());
        // A waiver speaks for the group, so it is written only by a leader an administrator has given waivers to.
        if (! $rules->usesWaivers()) {
            $data['waiver'] = null;
        }
        $event = empty($data['repeat'])
            ? GroupEvents::save($group, $request->user(), $data)
            : RepeatingEvents::create($group, $request->user(), $data);
        // A member who schedules an event runs it.
        if (! $rules->schedulesEvents()) {
            EventHosts::ask($event, $request->user(), $request->user(), 'host', wholeSeries: true);
        }
        GroupNotices::announceNew($group, $event, $request->user());
        ModerationLog::record('event_scheduled', $group, $request->user(), null, $event->title);

        return $this->toEvent($group, $event, $event->status === 'draft' ? 'event_draft_saved' : 'event_scheduled');
    }

    public function edit(Request $request, CommunityGroup $group, string $uuid): Response
    {
        [$event, $rules] = $this->authorizeManager($request, $group, $uuid);

        return $this->form($group, $rules, $event);
    }

    public function update(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        [$event, $rules] = $this->authorizeManager($request, $group, $uuid);
        $data = $request->validate(GroupEvents::rules($group, $event, $rules->schedulesEvents()), GroupEvents::messages());
        if (! $rules->usesWaivers()) {
            $data['waiver'] = $event->settings?->waiver;
        }
        $note = $request->validate(['waiver_note' => ['nullable', 'string', 'max:200']])['waiver_note'] ?? null;
        $note = $note === null || trim($note) === '' ? null : trim($note);
        $wasDraft = $event->status === 'draft';
        $oldWaiver = $event->settings?->waiver;
        $following = $event->group_series_id !== null && ($data['scope'] ?? 'one') === 'following';
        // The waivers of this and the later dates as they stand, to see which of them the change alters.
        $waiversBefore = $following
            ? Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $event->group_series_id)->where('series_index', '>=', $event->series_index)
                ->with('settings')->get()->mapWithKeys(fn (Event $other) => [$other->id => $other->settings?->waiver])
            : collect();
        if ($following) {
            abort_unless($event->start_at->isFuture() && $rules->changesSeries($event), 403);
            RepeatingEvents::changeFollowing($group, $request->user(), $event, $data);
        } else {
            $before = GroupEvents::formValues($event);
            GroupEvents::save($group, $request->user(), $data, $event);
            // A date of a series that was changed on its own keeps its change from then on.
            if ($event->group_series_id !== null && GroupEvents::formValues($event->refresh()) != $before) {
                $event->forceFill(['series_exception' => true])->save();
            }
        }
        // Publishing a draft is the first the members hear of it.
        if ($wasDraft) {
            GroupNotices::announceNew($group, $event->refresh(), $request->user());
        }
        ModerationLog::record('event_changed', $group, $request->user(), null, $event->title);

        // The one who changed the waiver chose, when saving, whether to tell the people it affects.
        $newWaiver = $event->refresh()->load('settings')->settings?->waiver;
        if ($rules->usesWaivers() && $request->boolean('notify_waiver') && $newWaiver !== null) {
            $told = $following
                ? GroupNotices::queueWaiverChangedSeries(
                    Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $event->group_series_id)->where('series_index', '>=', $event->series_index)
                        ->whereIn('id', $waiversBefore->keys())->with('settings')->orderBy('series_index')->get()
                        ->filter(fn (Event $other) => $other->settings?->waiver !== null && $other->settings->waiver !== $waiversBefore->get($other->id)),
                    $request->user(),
                    $note,
                )
                : ($newWaiver !== $oldWaiver ? GroupNotices::queueWaiverChanged($event, $request->user(), $note) : 0);
            if ($told > 0) {
                return $this->toEvent($group, $event, 'waiver_told');
            }
        }

        return $this->toEvent($group, $event, $event->status === 'draft' ? 'event_draft_saved' : 'saved');
    }

    /** Asks the people going or waiting who have not accepted the waiver to do so. Once a day at most. */
    public function remindWaiver(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        [$event, $rules] = $this->authorizeManager($request, $group, $uuid);
        abort_unless($rules->usesWaivers() && $event->settings?->waiver !== null, 403);
        if (GroupNotices::waiverNoticeRecent($event)) {
            return back()->with('error', __('groups.refused.waiver_reminded_today'));
        }
        GroupNotices::queueWaiverChanged($event);

        return back()->with('success', __('groups.done.waiver_reminded'));
    }

    public function cancel(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        return $this->setStatus($request, $group, $uuid, 'scheduled', 'cancelled', 'event_cancelled');
    }

    public function restore(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        return $this->setStatus($request, $group, $uuid, 'cancelled', 'scheduled', 'event_restored');
    }

    /** Puts an event off with no new date. Giving it one, under Edit, puts it back on. */
    public function postpone(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        [$event] = $this->authorizeManager($request, $group, $uuid);
        abort_unless($event->status === 'scheduled' && $event->lastMoment()->isFuture(), 403);

        $event->settings()->updateOrCreate([], ['postponed_at' => now()]);
        $event->unsetRelation('settings');
        $event->forceFill(['status' => 'postponed', ...$event->group_series_id !== null ? ['series_exception' => true] : []])->save();
        GroupNotices::queueForAnswered($event, 'postponed', $request->user());
        ModerationLog::record('event_postponed', $group, $request->user(), null, $event->title);

        return $this->toEvent($group, $event, 'event_postponed');
    }

    /** Ends a repeating event from this date on. */
    public function endSeries(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        [$event, $rules] = $this->authorizeManager($request, $group, $uuid);
        abort_unless($event->group_series_id !== null && $event->series?->ended_at === null && $rules->changesSeries($event), 403);

        RepeatingEvents::end($event, $request->user());
        ModerationLog::record('series_ended', $group, $request->user(), null, $event->title);

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.series_ended'));
    }

    /** Only a draft is deleted: anything members have seen is cancelled, so that they can see it was. */
    public function destroy(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        [$event] = $this->authorizeManager($request, $group, $uuid);
        abort_unless($event->status === 'draft', 403);
        $event->delete();
        ModerationLog::record('event_deleted', $group, $request->user(), null, $event->title);

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.event_deleted'));
    }

    private function setStatus(Request $request, CommunityGroup $group, string $uuid, string $from, string $to, string $done): RedirectResponse
    {
        [$event] = $this->authorizeManager($request, $group, $uuid);
        // A postponed event can be cancelled, and is put back as postponed.
        abort_unless($event->status === $from || ($to === 'cancelled' && $event->status === 'postponed'), 403);
        if ($to === 'scheduled' && $event->settings?->postponed_at !== null) {
            $to = 'postponed';
        }
        $event->update(['status' => $to]);
        if ($to === 'cancelled' || $to === 'postponed') {
            GroupNotices::queueForAnswered($event, $to, $request->user());
        } else {
            GroupNotices::restored($event, $request->user());
        }
        ModerationLog::record($done, $group, $request->user(), null, $event->title);

        return $this->toEvent($group, $event, $done);
    }

    /** The event's photos, for someone who may see its conversation. */
    private function album(CommunityGroup $group, Event $event, User $user): array
    {
        $may = Conversations::mayPost($group, $event, $user);
        $paused = $may ? Conversations::pausedNote($group, $user) : null;

        $photos = Photos::listFor($group, $event, $user)->limit(Photos::PER_PAGE + 1)->get();

        return [
            'photos' => $photos->take(Photos::PER_PAGE)->map(fn (GroupPhoto $photo) => Photos::card($group, $photo, $user)),
            // The rest are in the group's album.
            'more' => $photos->count() > Photos::PER_PAGE,
            'maxBytes' => Photos::maxBytes(),
            'canAdd' => $may && $paused === null,
            'pausedNote' => $paused,
        ];
    }

    private function find(CommunityGroup $group, string $uuid): Event
    {
        return $group->events()->where('events.uuid', $uuid)->firstOrFail();
    }

    /** @param  array<string, mixed>|null  $copy  what a new event starts from */
    private function form(CommunityGroup $group, GroupRules $rules, ?Event $event, ?array $copy = null, ?string $date = null): Response
    {
        $series = $event?->series;
        $canBePublic = GroupEvents::mayBePublic($group, $event, $rules->schedulesEvents());

        return Inertia::render('groups/events/form', [
            'group' => ['name' => $group->name, 'slug' => $group->slug, 'active' => $group->status === 'active'],
            'event' => $event ? [...GroupEvents::formValues($event), 'until' => $series?->until?->toDateString() ?? ''] : null,
            // A copy of an event has no date yet, the one thing it must choose; a date poll brings the date.
            'copy' => $copy === null ? null : [
                ...$copy, 'uuid' => null, 'date' => $date ?? '', 'draft' => false, 'publish_at' => '',
                ...$canBePublic ? [] : ['audience' => 'group'],
            ],
            // How many are going or waiting who would be asked to accept a changed waiver.
            'waiverAudience' => $event === null ? 0 : $event->responses()->whereIn('answer', ['going', 'waitlisted'])->count(),
            'templates' => $event === null && $rules->schedulesEvents() ? EventTemplates::names($group) : [],
            'postponed' => $event?->status === 'postponed',
            'series' => $series && $series->ended_at === null && $event->start_at->isFuture() && $rules->changesSeries($event)
                ? ['frequency' => $series->frequency]
                : null,
            'places' => EventDetails::places($group, $rules),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'groupTopics' => $group->categories()->pluck('categories.id'),
            'canBePublic' => $canBePublic,
            'canSetWaiver' => $rules->usesWaivers(),
            'towns' => collect(OutdoorWeather::towns())->map(fn (string $name, int $id) => ['id' => $id, 'name' => $name])->values(),
            // Offered first when a leader ticks "outdoors".
            'groupCity' => $group->city,
        ]);
    }

    private function toEvent(CommunityGroup $group, Event $event, string $message): RedirectResponse
    {
        return redirect()->route('groups.events.show', [$group->slug, $event->uuid])->with('success', __("groups.done.{$message}"));
    }

    private function authorizeCreator(Request $request, CommunityGroup $group): GroupRules
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $rules = GroupRules::for($group, $user);
        abort_unless($rules->createsEvents(), 403);

        return $rules;
    }

    /** @return array{Event, GroupRules} the event, for a leader or one of its hosts */
    /** Keeps the event at the top of the group's page, or lets it go back in order. */
    public function pin(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $user), 404);
        $on = (bool) $request->validate(['pinned' => 'required|boolean'])['pinned'];
        abort_unless(PinnedEvents::mayPin($group, $event, $user) || (! $on && Conversations::moderates($group, $user)), 403);

        return PinnedEvents::set($group, $event, $user, $on)
            ? back()->with('success', __($on ? 'groups.done.event_pinned' : 'groups.done.event_unpinned'))
            : back()->with('error', __('groups.refused.pinned_most', ['most' => PinnedEvents::MOST]));
    }

    private function authorizeManager(Request $request, CommunityGroup $group, string $uuid): array
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $this->find($group, $uuid);
        $rules = GroupRules::for($group, $user);
        abort_unless($rules->managesEvent($event), 403);

        return [$event, $rules];
    }
}
