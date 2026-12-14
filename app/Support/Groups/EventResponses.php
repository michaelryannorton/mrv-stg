<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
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
    public static function answer(Event $event, User $user, string $choice, bool $hideName, ?array $guests = null, ?array $answers = null): ?EventResponse
    {
        return DB::transaction(function () use ($event, $user, $choice, $hideName, $guests, $answers) {
            self::lock($event);
            $response = $event->responses()->firstOrNew(['user_id' => $user->id]);
            $before = $response->answer;
            $had = count($response->guests ?? []);
            $guests = $choice === 'going' ? array_values($guests ?? $response->guests ?? []) : [];
            $party = 1 + count($guests);
            $approval = (bool) $event->settings()->value('approval');

            // Someone already going who asks to bring more is told there is no room, and keeps what they had.
            if ($choice === 'going' && $before === 'going' && count($guests) > $had && self::room($event) < count($guests) - $had) {
                return null;
            }

            // Saying "going" again keeps the place, or the turn on the waitlist, that the person already has.
            $answer = match (true) {
                $choice !== 'going' => $choice,
                in_array($before, ['going', 'waitlisted'], true) => $before,
                $approval && $response->approved_at === null => $response->refused_at === null ? 'requested' : 'not_approved',
                self::room($event) < $party => 'waitlisted',
                default => 'going',
            };
            $response->fill([
                'answer' => $answer,
                'hide_name' => $hideName,
                'guests' => $guests === [] ? null : $guests,
                // Asked of those signing up, and not kept for anyone else.
                'answers' => $choice === 'going' ? ($answers ?? $response->answers) : null,
                'waitlisted_at' => $answer === 'waitlisted' ? ($response->waitlisted_at ?? now()) : null,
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
            $answer = self::room($event) < $response->party() ? 'waitlisted' : 'going';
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

    /** Gives open places to the people who have waited longest, passing over a party too big for what is left. */
    public static function moveUp(Event $event): void
    {
        $room = self::room($event);
        $moved = collect();
        foreach ($event->responses()->where('answer', 'waitlisted')->orderBy('waitlisted_at')->orderBy('id')->get() as $waiting) {
            if ($waiting->party() <= $room) {
                $waiting->update(['answer' => 'going', 'waitlisted_at' => null]);
                $moved->push($waiting);
                $room -= $waiting->party();
            }
        }

        GroupNotices::queue($event, $moved->pluck('user_id'), 'moved_up');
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
        $joins = $outsider && Outsiders::mayAnswer($group, $event, $user);
        // Someone outside who already answered can still give it up, whatever the group has changed since.
        $leaves = $outsider && ! $joins && $mine !== null && $mine->answer !== 'declined';
        $shown = fn (Collection $responses) => $responses->reject(fn (EventResponse $r) => in_array($r->user_id, $blocked, true))->values();
        // Guests' names and answers go to those who run the event, and back to the person who gave them.
        $rows = fn (Collection $responses) => $shown($responses)
            ->map(fn (EventResponse $r) => [
                'id' => $r->id, 'name' => $r->user->name, 'nameHidden' => $r->hide_name, 'guests' => $r->guests ?? [],
                'member' => isset($members[$r->user_id]),
                'answers' => array_map(fn (array $a) => ['question' => $a['question'], 'answer' => $a['answer']], $r->answers ?? []),
                'waiver' => $signed === null ? null : in_array($r->user_id, $signed, true),
            ])->all();
        $heads = $going->sum(fn (EventResponse $r) => $r->party());
        $window = self::window($event);
        $waitingAt = $waiting->search(fn (EventResponse $r) => $r->user_id === $user->id);

        // A group that keeps its member list to its leaders keeps its guest lists too.
        $names = ! $leads && $member && $list === 'members' && $group->showsMembersTo($user)
            ? $shown($going)->reject(fn (EventResponse $r) => $r->hide_name && $r->user_id !== $user->id)->map(fn (EventResponse $r) => $r->user->name)->values()->all()
            : null;

        return [
            'canAnswer' => ($member && self::isOpen($group, $event)) || $joins || ($leaves && self::isOpen($group, $event)),
            'onlyDecline' => $leaves,
            'mine' => $mine?->answer,
            'hideName' => (bool) $mine?->hide_name,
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
            'canRemove' => $rules->managesEvent($event),
            'canBlock' => $rules->editsSettings(),
        ];
    }

    private static function local(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('LLL');
    }

    /** Places left; a number with no practical end where there is no limit. */
    private static function room(Event $event): int
    {
        $capacity = $event->settings()->value('capacity');
        if ($capacity === null) {
            return PHP_INT_MAX;
        }

        return max(0, $capacity - $event->responses()->where('answer', 'going')->get()->sum(fn (EventResponse $r) => $r->party()));
    }

    private static function lock(Event $event): void
    {
        Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereKey($event->id)->lockForUpdate()->first();
    }
}
