<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventResponse;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is coming to a group's event: answering, the limit on places, the waitlist, and who may see which names. Changes
 * to one event's answers are made while holding a lock on it, so two people cannot take the last place.
 */
class EventResponses
{
    public static function isOpen(CommunityGroup $group, Event $event): bool
    {
        return $group->status !== 'archived' && $event->status === 'scheduled' && $event->start_at->isFuture();
    }

    /**
     * Where sign-up stands: not yet open, open, or closed. Both times are counted back from the start.
     *
     * @return array{stage: 'before'|'open'|'after', opens: ?CarbonInterface, closes: ?CarbonInterface}
     */
    public static function window(Event $event): array
    {
        $settings = $event->settings;
        $opens = $settings?->opens_days ? $event->start_at->copy()->subDays($settings->opens_days) : null;
        $closes = $settings?->closes_hours ? $event->start_at->copy()->subHours($settings->closes_hours) : null;
        $stage = match (true) {
            $opens !== null && now()->lt($opens) => 'before',
            $closes !== null && now()->gte($closes) => 'after',
            default => 'open',
        };

        return ['stage' => $stage, 'opens' => $opens, 'closes' => $closes];
    }

    /** After sign-up closes a person can still give up their place, or bring fewer people. */
    public static function mayStill(Event $event, ?EventResponse $mine, string $choice, ?array $guests): bool
    {
        return match (self::window($event)['stage']) {
            'open' => true,
            'before' => false,
            'after' => $mine !== null && ($choice === 'declined'
                || ($choice === 'going' && in_array($mine->answer, ['going', 'waitlisted', 'requested'], true)
                    && count($guests ?? $mine->guests ?? []) <= count($mine->guests ?? []))),
        };
    }

    /**
     * @param  list<string>|null  $guests  a name, or an empty string, for each; null leaves them as they are
     * @param  list<array{id: string, question: string, answer: string}>|null  $answers  null leaves them as they are
     * @return EventResponse|null null when there is not room for that many more, and nothing was changed
     */
    public static function answer(Event $event, User $user, string $choice, bool $hideName, ?array $guests = null, ?array $answers = null, ?string $admission = null, ?array $guestAdmissions = null, ?array $guestAnswers = null, ?string $mode = null): ?EventResponse
    {
        return DB::transaction(function () use ($event, $user, $choice, $hideName, $guests, $answers, $admission, $guestAdmissions, $guestAnswers, $mode) {
            self::lock($event);
            $response = $event->responses()->firstOrNew(['user_id' => $user->id]);
            $before = $response->answer;
            $guests = $choice === 'going' ? array_values($guests ?? $response->guests ?? []) : [];
            $approval = (bool) $event->settings()->value('approval');
            // The kind of place for the person and each guest, and the guests' answers, line up with the guests' names.
            $admission = $choice === 'going' ? ($admission ?? $response->admission) : null;
            $kinds = $choice === 'going' ? self::aligned($guestAdmissions ?? $response->guest_admissions, count($guests)) : [];
            $guestAnswers = $choice === 'going' ? self::aligned($guestAnswers ?? $response->guest_answers, count($guests)) : [];
            // In an event that offers both, a person is in the room or online. Online is one place: no guests, no kind of place.
            $mode = EventAdmissions::hybrid($event) && $choice === 'going' ? ($mode ?? $response->mode ?? 'in_person') : ($response->mode ?? 'in_person');
            if ($mode === 'online' && $choice === 'going') {
                [$guests, $admission, $kinds, $guestAnswers] = [[], null, [], []];
            }
            $needs = EventAdmissions::needsOf($event, $user->id, $admission, $guests, $kinds, $mode);

            // Someone already going who asks for more places, or for another kind, is told there is no room, and keeps what they had.
            if ($choice === 'going' && $before === 'going') {
                $more = EventAdmissions::added($needs, $response->needs());
                if ($more !== [] && ! EventAdmissions::fits($event, $more)) {
                    return null;
                }
            }

            // Saying "going" again keeps the place, or the turn on the waitlist, that the person already has.
            $answer = match (true) {
                $choice !== 'going' => $choice,
                in_array($before, ['going', 'waitlisted'], true) => $before,
                $approval && $response->approved_at === null => $response->refused_at === null ? 'requested' : 'not_approved',
                ! EventAdmissions::fits($event, $needs, $response) => 'waitlisted',
                default => 'going',
            };
            $response->fill([
                'answer' => $answer,
                'hide_name' => $hideName,
                'guests' => $guests === [] ? null : $guests,
                'admission' => $admission,
                'mode' => $mode,
                'guest_admissions' => $guests === [] || array_filter($kinds) === [] ? null : $kinds,
                'guest_answers' => $guests === [] || array_filter($guestAnswers) === [] ? null : $guestAnswers,
                // Asked of those signing up, and not kept for anyone else.
                'answers' => $choice === 'going' ? ($answers ?? $response->answers) : null,
                'waitlisted_at' => $answer === 'waitlisted' ? ($response->waitlisted_at ?? now()) : null,
                'offered_at' => $answer === 'waitlisted' ? $response->offered_at : null,
                'offer_expires_at' => $answer === 'waitlisted' ? $response->offer_expires_at : null,
            ])->save();

            if ($answer === 'going' && $before !== 'going') {
                GroupNotices::queue($event, [$user->id], 'confirmed');
            }
            if ($answer === 'requested' && $before !== 'requested') {
                GroupNotices::queueRequest($event);
            }
            self::moveUp($event);

            return $response->refresh();
        });
    }

    /** A leader or host lets someone who asked come. They still take their turn if the event is full. */
    public static function approve(Event $event, EventResponse $response): string
    {
        return DB::transaction(function () use ($event, $response) {
            self::lock($event);
            $answer = ! EventAdmissions::fits($event, $response->needs(), $response) ? 'waitlisted' : 'going';
            $response->fill([
                'answer' => $answer,
                'approved_at' => now(),
                'refused_at' => null,
                'waitlisted_at' => $answer === 'waitlisted' ? now() : null,
            ])->save();
            GroupNotices::queue($event, [$response->user_id], $answer === 'going' ? 'confirmed' : 'approved_waiting');

            return $answer;
        });
    }

    public static function refuse(Event $event, EventResponse $response): void
    {
        $response->fill(['answer' => 'not_approved', 'refused_at' => now()])->save();
        GroupNotices::queue($event, [$response->user_id], 'not_approved');
    }

    public static function remove(Event $event, EventResponse $response): void
    {
        DB::transaction(function () use ($event, $response) {
            self::lock($event);
            $response->delete();
            self::moveUp($event);
        });
    }

    /**
     * What happens when a place is open, by the event's setting: the people who have waited longest are moved up, or
     * are each offered a place for a time, or nothing happens and a leader chooses. A party too big for what is left
     * is passed over.
     */
    public static function moveUp(Event $event): void
    {
        $mode = $event->settings?->waitlist_mode ?? 'auto';
        if ($mode === 'manual') {
            return;
        }
        $moved = collect();
        $hours = max(1, (int) ($event->settings?->offer_hours ?? 24));
        foreach ($event->responses()->where('answer', 'waitlisted')->whereNull('offered_at')->orderBy('waitlisted_at')->orderBy('id')->get() as $waiting) {
            if (! EventAdmissions::fits($event, $waiting->needs(), $waiting)) {
                continue;
            }
            if ($mode === 'offer') {
                // Held for them until the time is up, or the event starts.
                $waiting->update(['offered_at' => now(), 'offer_expires_at' => min(now()->addHours($hours), $event->start_at)]);
            } else {
                $waiting->update(['answer' => 'going', 'waitlisted_at' => null]);
            }
            $moved->push($waiting);
        }

        GroupNotices::queue($event, $moved->pluck('user_id'), $mode === 'offer' ? 'offered' : 'moved_up');
    }

    /** The person takes the place held for them. */
    public static function claim(Event $event, User $user): bool
    {
        return DB::transaction(function () use ($event, $user) {
            self::lock($event);
            $response = $event->responses()->where('user_id', $user->id)->where('answer', 'waitlisted')->whereNotNull('offered_at')->first();
            if ($response === null) {
                return false;
            }
            if ($response->offer_expires_at !== null && $response->offer_expires_at->isPast()) {
                self::lapse($event, $response);

                return false;
            }
            $response->update(['answer' => 'going', 'waitlisted_at' => null, 'offered_at' => null, 'offer_expires_at' => null]);
            GroupNotices::queue($event, [$user->id], 'confirmed');

            return true;
        });
    }

    /** A leader lets a waiting person in now, if there is room for them and those they bring. */
    public static function admit(Event $event, EventResponse $response): bool
    {
        return DB::transaction(function () use ($event, $response) {
            self::lock($event);
            $response->refresh();
            // A place held for this person is theirs to use.
            if ($response->answer !== 'waitlisted' || ! EventAdmissions::fits($event, $response->needs(), $response)) {
                return false;
            }
            $response->update(['answer' => 'going', 'waitlisted_at' => null, 'offered_at' => null, 'offer_expires_at' => null]);
            GroupNotices::queue($event, [$response->user_id], 'moved_up');

            return true;
        });
    }

    /** Puts a waiting person one place higher or lower, or first. Those waiting keep the order they are left in. */
    public static function reorder(Event $event, EventResponse $response, string $move): void
    {
        DB::transaction(function () use ($event, $response, $move) {
            self::lock($event);
            $line = $event->responses()->where('answer', 'waitlisted')->orderBy('waitlisted_at')->orderBy('id')->get();
            // Where the event offers the room and an online place, each has its own line, and a move is within it.
            if (EventAdmissions::hybrid($event)) {
                $line = $line->filter(fn (EventResponse $r) => $r->mode === $response->mode)->values();
            }
            $at = $line->search(fn (EventResponse $r) => $r->id === $response->id);
            if ($at === false) {
                return;
            }
            $order = $line->values()->all();
            $to = match ($move) {
                'up' => max(0, $at - 1),
                'down' => min(count($order) - 1, $at + 1),
                default => 0,
            };
            array_splice($order, $at, 1);
            array_splice($order, $to, 0, [$response]);
            $base = ($line->first()->waitlisted_at ?? now())->copy();
            foreach ($order as $index => $row) {
                $row->update(['waitlisted_at' => $base->copy()->addSeconds($index)]);
            }
        });
    }

    /** An offer that was not taken in time: the person is off the waitlist and told, and the next is offered the place. */
    public static function lapse(Event $event, EventResponse $response): void
    {
        $response->update(['answer' => 'declined', 'waitlisted_at' => null, 'offered_at' => null, 'offer_expires_at' => null]);
        GroupNotices::queue($event, [$response->user_id], 'offer_lapsed');
        self::moveUp($event);
    }

    /** Ends the offers whose time is up. */
    public static function expireOffers(): int
    {
        $lapsed = 0;
        $events = EventResponse::whereNotNull('offered_at')->where('offer_expires_at', '<=', now())->pluck('event_id')->unique();
        foreach (Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereIn('id', $events)->get() as $event) {
            DB::transaction(function () use ($event, &$lapsed) {
                self::lock($event);
                foreach ($event->responses()->whereNotNull('offered_at')->where('offer_expires_at', '<=', now())->orderBy('offer_expires_at')->get() as $response) {
                    self::lapse($event, $response);
                    $lapsed++;
                }
            });
        }

        return $lapsed;
    }

    /** Where approval is turned off, the people who were waiting for it are in, in the order they asked. */
    public static function admitRequested(Event $event): void
    {
        foreach ($event->responses()->where('answer', 'requested')->orderBy('updated_at')->orderBy('id')->get() as $response) {
            self::approve($event, $response);
        }
    }

    /**
     * Takes a person off the events still to come, in one group or everywhere, when they leave it or their account
     * goes. What they answered about past events stays.
     */
    public static function withdraw(int $userId, ?int $groupId = null): void
    {
        $events = Event::withoutGlobalScope(Event::PUBLIC_ONLY)
            ->whereNotNull('community_group_id')
            ->when($groupId, fn ($query) => $query->where('community_group_id', $groupId))
            ->where(fn ($ahead) => $ahead->where('start_at', '>', now())->orWhere('status', 'postponed'))
            ->whereIn('id', EventResponse::where('user_id', $userId)->select('event_id'))
            ->get();

        foreach ($events as $event) {
            self::remove($event, $event->responses()->where('user_id', $userId)->firstOrFail());
        }
    }

    /**
     * What one person is told about who is coming.
     *
     * @return array<string, mixed>
     */
    public static function view(CommunityGroup $group, Event $event, User $user): array
    {
        $rules = GroupRules::for($group, $user);
        // A host of this event sees what a leader sees of it.
        $leads = $rules->editsSettings() || $rules->hostsEvent($event);
        $member = $group->membershipFor($user) !== null;
        $capacity = $event->settings?->capacity;
        $list = $event->settings?->guest_list ?? 'members';
        $blocked = Blocks::hiddenFrom($user);

        $all = $event->responses()->with('user:id,name')->orderBy('created_at')->orderBy('id')->get();
        $signed = EventQuestions::acceptedBy($event);
        $of = fn (string $answer) => $all->where('answer', $answer)->values();
        $going = $of('going');
        $waiting = $of('waitlisted')->sortBy([['waitlisted_at', 'asc'], ['id', 'asc']])->values();
        $mine = $all->firstWhere('user_id', $user->id);
        $members = $leads ? $group->activeMemberships()->pluck('user_id')->flip() : collect();
        $outsider = ! $member && Outsiders::is($group, $user);
        // Where every kind of place is for members, a person outside has none to take, and is offered to ask to join instead.
        $noPlace = $outsider && EventAdmissions::onlyForMembers($event);
        $joins = $outsider && ! $noPlace && Outsiders::mayAnswer($group, $event, $user);
        // Someone outside who already answered can still give it up, whatever the group has changed since.
        $leaves = $outsider && ! $joins && $mine !== null && $mine->answer !== 'declined';
        $shown = fn (Collection $responses) => $responses->reject(fn (EventResponse $r) => in_array($r->user_id, $blocked, true))->values();
        // Guests' names and answers go to those who run the event, and back to the person who gave them.
        $rows = fn (Collection $responses) => $shown($responses)
            ->map(fn (EventResponse $r) => [
                'id' => $r->id, 'name' => $r->user->name, 'nameHidden' => $r->hide_name,
                'admission' => EventAdmissions::name($event, $r->admission),
                'mode' => $r->mode,
                'guests' => collect($r->guests ?? [])->map(fn ($guest, $at) => trim($guest.(($kind = EventAdmissions::name($event, ($r->guest_admissions[$at] ?? null) ?: $r->admission)) ? ' ('.$kind.')' : '')))->all(),
                'guestAnswers' => collect($r->guest_answers ?? [])->map(fn ($given) => array_map(fn (array $a) => ['question' => $a['question'], 'answer' => $a['answer']], $given ?? []))->all(),
                'member' => isset($members[$r->user_id]),
                'offeredUntil' => $r->answer === 'waitlisted' && $r->offered_at !== null ? self::local($r->offer_expires_at) : null,
                'answers' => array_map(fn (array $a) => ['question' => $a['question'], 'answer' => $a['answer']], $r->answers ?? []),
                'waiver' => $signed === null ? null : in_array($r->user_id, $signed, true),
            ])->all();
        $added = $event->addedGuests()->orderBy('id')->get(['id', 'name', 'walk_in']);
        $heads = $going->sum(fn (EventResponse $r) => $r->places()) + $added->count();
        $online = $going->sum(fn (EventResponse $r) => $r->onlinePlaces());
        $window = self::window($event);
        // Where the event offers the room and an online place, each has its own waitlist.
        $waitingLine = $mine !== null && EventAdmissions::hybrid($event) ? $waiting->filter(fn (EventResponse $r) => $r->mode === $mine->mode)->values() : $waiting;
        $waitingAt = $waitingLine->search(fn (EventResponse $r) => $r->user_id === $user->id);

        // A group that keeps its member list to its leaders keeps its guest lists too.
        $names = ! $leads && $member && $list === 'members' && $group->showsMembersTo($user)
            ? $shown($going)->reject(fn (EventResponse $r) => $r->hide_name && $r->user_id !== $user->id)->map(fn (EventResponse $r) => $r->user->name)->values()->all()
            : null;

        return [
            'canAnswer' => ($member && self::isOpen($group, $event)) || $joins || ($leaves && self::isOpen($group, $event)),
            'onlyDecline' => $leaves,
            'mine' => $mine?->answer,
            'hideName' => (bool) $mine?->hide_name,
            'admissions' => EventAdmissions::status($event, $member),
            'noPlaceForYou' => $noPlace,
            'admission' => $mine?->admission,
            // Where the event offers the room and an online place: which the person chose and what is left of each.
            'hybrid' => ($modes = EventAdmissions::modes($event)) === null ? null : ['mine' => $mine?->mode ?? 'in_person', 'onlineGoing' => $online, ...$modes],
            'guestAdmissions' => array_values($mine?->guest_admissions ?? []),
            'guestQuestions' => (bool) $event->settings?->guest_questions && ! empty($event->settings?->questions),
            'guestAnswers' => array_values($mine?->guest_answers ?? []),
            'waitlistMode' => $event->settings?->waitlist_mode ?? 'auto',
            'offer' => $mine?->answer === 'waitlisted' && $mine->offered_at !== null ? ['until' => self::local($mine->offer_expires_at)] : null,
            'waitlistPlace' => $waitingAt === false ? null : $waitingAt + 1,
            'capacity' => $capacity,
            'full' => $capacity !== null && $heads >= $capacity,
            'goingCount' => $leads || ($member && $list !== 'leaders') ? $heads : null,
            'guestLimit' => max((int) $event->settings?->guest_limit, count($mine?->guests ?? [])),
            'guests' => $mine?->guests ?? [],
            'questions' => $event->settings?->questions ?? [],
            'answers' => (object) array_column($mine?->answers ?? [], 'answer', 'id'),
            'waiver' => $event->settings?->waiver === null ? null : [
                'text' => $event->settings->waiver,
                'version' => EventQuestions::version($event),
                'acceptedAt' => ($accepted = EventQuestions::accepted($event, $user)) ? self::local($accepted->accepted_at) : null,
            ],
            'approval' => (bool) $event->settings?->approval,
            'window' => $window['stage'],
            'opens' => $window['opens'] ? self::local($window['opens']) : null,
            'closes' => $window['closes'] ? self::local($window['closes']) : null,
            'names' => $names,
            'roster' => $leads ? [
                'requested' => $rows($of('requested')),
                'notApproved' => $rows($of('not_approved')),
                'going' => $rows($going),
                'waiting' => $rows($waiting),
                'interested' => $rows($of('interested')),
                'declined' => $rows($of('declined')),
            ] : null,
            'added' => $leads ? $added->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'walkIn' => $g->walk_in])->all() : null,
            'selfCheckIn' => $member && $event->settings?->self_check_in && $mine?->answer === 'going' && ! in_array($user->id, CheckIns::onlineIds($event), true) && CheckIns::isOpen($event)
                ? ['done' => EventCheckin::where('event_id', $event->id)->where('user_id', $user->id)->exists(), 'needsCode' => (bool) $event->settings?->require_code]
                : null,
            'canRemove' => $rules->managesEvent($event),
            'canRemindWaiver' => $rules->usesWaivers() && $signed !== null && $going->merge($waiting)->contains(fn (EventResponse $r) => ! in_array($r->user_id, $signed, true)),
            'canBlock' => $rules->editsSettings(),
        ];
    }

    private static function local(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('LLL');
    }

    /** The places in use: those going and the people they bring, and those a leader added by name. */
    public static function placesTaken(Event $event): int
    {
        return $event->responses()->where('answer', 'going')->get()->sum(fn (EventResponse $r) => $r->places())
            + $event->addedGuests()->count();
    }

    /**
     * A list kept in the order of the guests' names: cut or padded with nothing to the number of guests.
     *
     * @return list<mixed>
     */
    private static function aligned(?array $list, int $count): array
    {
        return array_slice(array_pad(array_values($list ?? []), $count, null), 0, $count);
    }

    private static function lock(Event $event): void
    {
        Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereKey($event->id)->lockForUpdate()->first();
    }
}
