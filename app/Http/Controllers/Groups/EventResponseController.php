<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\ModerationLog;
use App\Support\Groups\EventAdmissions;
use App\Support\Groups\EventInvites;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\Outsiders;
use App\Support\Groups\PublicGroupEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Answering a group event, by members and, for a public one, by people outside the group; and its leaders and hosts
 * approving people or taking them off the list.
 */
class EventResponseController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        if (Outsiders::is($group, $user)) {
            // From a public event's page, on the event's own terms.
            $event = PublicGroupEvent::find($group, $uuid);
            abort_if($event === null, 404);
            $leaving = $request->input('answer') === 'declined' && $event->responses()->where('user_id', $user->id)->exists();
            abort_unless($leaving || Outsiders::mayAnswer($group, $event, $user) || ! EventResponses::isOpen($group, $event), 403);
        } else {
            $event = $this->find($request, $group, $uuid);
            // An administrator looking in from outside the group does not take up a place.
            abort_unless($group->membershipFor($user) !== null, 403);
        }
        if (! EventResponses::isOpen($group, $event)) {
            return back()->with('error', __('groups.refused.rsvp_closed'));
        }

        $mine = $event->responses()->where('user_id', $user->id)->first();
        $most = max((int) $event->settings?->guest_limit, count($mine?->guests ?? []));
        $data = $request->validate([
            'answer' => ['required', Rule::in(EventResponse::CHOICES)],
            'hide_name' => 'boolean',
            'guests' => ['nullable', 'array', 'list', "max:{$most}"],
            'guests.*' => 'nullable|string|max:80',
            'admission' => 'nullable|string|max:8',
            'mode' => ['nullable', Rule::in(['in_person', 'online'])],
            'guest_admissions' => 'nullable|array|list',
            'guest_admissions.*' => 'nullable|string|max:8',
            'guest_answers' => 'nullable|array|list',
            'guest_answers.*' => 'nullable|array',
            'guest_answers.*.*' => 'nullable|string|max:500',
            'answers' => 'nullable|array',
            'answers.*' => 'nullable|string|max:500',
            // Which text of the waiver the person ticked, so that a change in between is not accepted unread.
            'waiver' => 'nullable|string|size:64',
        ], ['guests.max' => __('groups.refused.too_many_guests')]);
        $guests = array_key_exists('guests', $data) ? array_map(fn (?string $name) => trim((string) $name), $data['guests'] ?? []) : null;

        // The kind of place, for the person and each guest, where the event has kinds.
        $admission = $request->has('admission') ? ($data['admission'] ?? null) : null;
        $kinds = array_key_exists('guest_admissions', $data) ? array_values($data['guest_admissions'] ?? []) : null;
        $typed = EventAdmissions::of($event) !== [];
        // An online place has no kind of place and no guests.
        $online = EventAdmissions::hybrid($event) && ($data['mode'] ?? $mine?->mode) === 'online';
        if ($online) {
            $guests = null;
        }
        if ($typed && ! $online && $data['answer'] === 'going') {
            $errors = [];
            $holdsKind = $mine?->admission !== null && EventAdmissions::has($event, $mine->admission);
            $member = $group->membershipFor($user) !== null;
            if ($request->has('admission') || ! $holdsKind) {
                if (! EventAdmissions::has($event, $admission)) {
                    $errors['admission'] = __('groups.refused.admission_required');
                } elseif (! EventAdmissions::allows($event, $admission, $member)) {
                    $errors['admission'] = __('groups.refused.admission_members_only');
                }
            }
            foreach ($kinds ?? [] as $at => $kind) {
                if (filled($kind) && ! EventAdmissions::has($event, $kind)) {
                    $errors["guest_admissions.{$at}"] = __('groups.refused.admission_required');
                }
            }
            // A place for members is for the member themselves: a guest, who may not be one, takes another kind.
            $own = $request->has('admission') ? $admission : $mine?->admission;
            foreach ($guests ?? $mine?->guests ?? [] as $at => $_) {
                $kind = ($kinds[$at] ?? $mine?->guest_admissions[$at] ?? null) ?: $own;
                if (EventAdmissions::membersOnly($event, $kind)) {
                    $errors["guest_admissions.{$at}"] = __('groups.refused.guest_members_only');
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }
        // Each guest answers the event's questions too, where the event asks it.
        $guestAnswers = null;
        if ($data['answer'] === 'going' && $event->settings?->guest_questions && ! empty($event->settings?->questions) && $guests !== null) {
            $guestAnswers = [];
            $errors = [];
            foreach (array_keys($guests) as $at) {
                try {
                    $guestAnswers[] = EventQuestions::answers($event, $data['guest_answers'][$at] ?? [], $mine?->guest_answers[$at] ?? null) ?? [];
                } catch (ValidationException $unanswered) {
                    foreach ($unanswered->errors() as $key => $messages) {
                        $errors["guest_answers.{$at}.".substr($key, strlen('answers.'))] = $messages[0];
                    }
                    $guestAnswers[] = [];
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        if (! EventResponses::mayStill($event, $mine, $data['answer'], $guests)) {
            return back()->with('error', __(EventResponses::window($event)['stage'] === 'before' ? 'groups.refused.signup_not_open' : 'groups.refused.signup_closed'));
        }
        // Signing up takes the answers and the waiver. Someone who already holds a place keeps it without them.
        $answers = null;
        $accepts = false;
        if ($data['answer'] === 'going') {
            $holds = in_array($mine?->answer, ['going', 'waitlisted', 'requested'], true);
            $version = EventQuestions::version($event);
            $accepts = $version !== null && ($data['waiver'] ?? null) === $version;
            // Everything missing is said at once.
            $errors = $version !== null && ! $accepts && ! $holds && EventQuestions::accepted($event, $user) === null
                ? ['waiver' => __('groups.refused.waiver_required')]
                : [];
            if (! $holds || array_key_exists('answers', $data)) {
                try {
                    $answers = EventQuestions::answers($event, $data['answers'] ?? [], $mine?->answers) ?? [];
                } catch (ValidationException $unanswered) {
                    $errors += $unanswered->errors();
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }
        $response = EventResponses::answer($event, $user, $data['answer'], (bool) ($data['hide_name'] ?? false), $guests, $answers, $admission, $kinds, $guestAnswers, EventAdmissions::hybrid($event) ? ($data['mode'] ?? null) : null);
        if ($response === null) {
            return back()->with('error', __('groups.refused.no_room'));
        }
        if ($accepts) {
            EventQuestions::accept($event, $user);
        }

        return back()->with('success', __("groups.done.rsvp_{$response->answer}"));
    }

    /** Approve someone who asked to come, or say no. */
    public function update(Request $request, CommunityGroup $group, string $uuid, int $response): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->managesEvent($event), 403);
        $data = $request->validate(['approve' => 'required|boolean']);
        $row = $event->responses()->whereKey($response)->firstOrFail();
        // Saying no is for someone still waiting; someone already in is taken off the list.
        abort_unless(in_array($row->answer, $data['approve'] ? ['requested', 'not_approved'] : ['requested'], true), 403);
        if (! EventResponses::isOpen($group, $event)) {
            return back()->with('error', __('groups.refused.rsvp_closed'));
        }

        if ($data['approve']) {
            EventResponses::approve($event, $row);
        } else {
            EventResponses::refuse($event, $row);
        }
        ModerationLog::record($data['approve'] ? 'rsvp_approved' : 'rsvp_refused', $group, $request->user(), $row->user_id, $event->title);

        return back()->with('success', __($data['approve'] ? 'groups.done.rsvp_approved' : 'groups.done.rsvp_refused'));
    }

    /** The person takes the place held for them. */
    public function claim(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless($group->membershipFor($request->user()) !== null || Outsiders::is($group, $request->user()), 403);
        if (! EventResponses::isOpen($group, $event) || ! EventResponses::claim($event, $request->user())) {
            return back()->with('error', __('groups.refused.offer_gone'));
        }

        return back()->with('success', __('groups.done.offer_taken'));
    }

    /** A leader or host lets a waiting person in now. */
    public function admit(Request $request, CommunityGroup $group, string $uuid, int $response): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->managesEvent($event), 403);
        $row = $event->responses()->whereKey($response)->where('answer', 'waitlisted')->firstOrFail();
        if (! EventResponses::isOpen($group, $event)) {
            return back()->with('error', __('groups.refused.rsvp_closed'));
        }
        if (! EventResponses::admit($event, $row)) {
            return back()->with('error', __('groups.refused.no_room_to_admit'));
        }
        ModerationLog::record('rsvp_approved', $group, $request->user(), $row->user_id, $event->title);

        return back()->with('success', __('groups.done.waitlist_admitted'));
    }

    /** A leader or host moves a waiting person up or down the line, or to the front. */
    public function move(Request $request, CommunityGroup $group, string $uuid, int $response): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->managesEvent($event), 403);
        $data = $request->validate(['move' => ['required', Rule::in(['up', 'down', 'top'])]]);
        $row = $event->responses()->whereKey($response)->where('answer', 'waitlisted')->firstOrFail();
        EventResponses::reorder($event, $row, $data['move']);

        return back()->with('success', __('groups.done.waitlist_moved'));
    }

    public function destroy(Request $request, CommunityGroup $group, string $uuid, int $response): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        abort_unless(GroupRules::for($group, $request->user())->managesEvent($event), 403);
        $row = $event->responses()->whereKey($response)->firstOrFail();
        // Stopping someone outside the group from answering again is for those who run the group.
        $block = $request->boolean('block');
        abort_if($block && (! GroupRules::for($group, $request->user())->editsSettings() || $group->membershipFor($row->user) !== null), 403);
        EventResponses::remove($event, $row);
        ModerationLog::record('rsvp_removed', $group, $request->user(), $row->user_id, $event->title);
        if ($block) {
            $group->block($row->user);
            ModerationLog::record('blocked', $group, $request->user(), $row->user_id);
        }

        return back()->with('success', __($block ? 'groups.done.rsvp_blocked' : 'groups.done.rsvp_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->where('events.uuid', $uuid)->firstOrFail();
        abort_if($event->status === 'draft' && ! GroupRules::for($group, $user)->managesEvent($event), 404);
        abort_unless(EventInvites::sees($group, $event, $user), 404);

        return $event;
    }
}
