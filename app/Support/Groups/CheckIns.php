<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventGuestCheckin;
use App\Models\EventResponse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Recording who came. */
class CheckIns
{
    private const HOURS_BEFORE = 2;

    private const DAYS_AFTER = 7;

    public static function isOpen(Event $event): bool
    {
        return $event->status === 'scheduled'
            && now()->between($event->start_at->copy()->subHours(self::HOURS_BEFORE), $event->lastMoment()->copy()->addDays(self::DAYS_AFTER));
    }

    /**
     * The people who can be checked in: those who answered that they might come and those already recorded; for the
     * group's leaders, every other member too. A helper is given names only.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function people(CommunityGroup $group, Event $event, User $viewer): array
    {
        $rules = GroupRules::for($group, $viewer);
        $sees = $rules->managesEvent($event);
        // Those taking part online are not at the door: they are listed by online() and counted by how they opened the link.
        $online = self::onlineIds($event);
        $answers = $event->responses()->whereIn('answer', GroupNotices::COMING)->whereNotIn('user_id', $online)->pluck('answer', 'user_id');
        $guests = $event->responses()->where('answer', 'going')->whereNotNull('guests')->pluck('guests', 'user_id');
        $present = EventCheckin::with('checkedBy:id,name')->where('event_id', $event->id)->get()->keyBy('user_id');
        $guestsHere = $event->settings?->guest_check_in
            ? EventGuestCheckin::where('event_id', $event->id)->get()->groupBy('user_id')->map(fn ($rows) => $rows->pluck('position')->all())
            : collect();
        $opened = $sees ? DB::table('event_joins')->where('event_id', $event->id)->pluck('user_id')->all() : [];

        // Whoever lets people in can ask for a waiver that is still missing.
        $signed = EventQuestions::acceptedBy($event);

        $ids = $answers->keys()->merge($present->keys());
        if ($rules->editsSettings()) {
            $ids = $ids->merge($group->activeMemberships()->pluck('user_id'));
        }
        $ids = $ids->diff($online);
        $order = ['going' => 0, 'waitlisted' => 1, 'interested' => 2];

        return User::whereIn('id', $ids->unique())->get(['id', 'name'])
            ->sortBy(fn (User $user) => [$order[$answers[$user->id] ?? ''] ?? 3, mb_strtolower($user->name)])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'answer' => $sees ? ($answers[$user->id] ?? null) : null,
                'present' => $present->has($user->id),
                // A helper needs these to let people in; guests are not checked in one by one.
                'guests' => $guests[$user->id] ?? [],
                'guestsHere' => $guestsHere[$user->id] ?? [],
                'recorded' => $sees && $present->has($user->id)
                    ? [
                        'by' => $present[$user->id]->checkedBy?->name,
                        'at' => $present[$user->id]->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('LT'),
                    ]
                    : null,
                'openedLink' => in_array($user->id, $opened, true),
                'noWaiver' => $signed !== null && ($answers[$user->id] ?? null) === 'going' && ! in_array($user->id, $signed, true),
            ])->values()->all();
    }

    /** @return list<int> those who said Going and chose to take part online, where the event offers it */
    public static function onlineIds(Event $event): array
    {
        return EventAdmissions::hybrid($event)
            ? $event->responses()->where('answer', 'going')->where('mode', 'online')->pluck('user_id')->all()
            : [];
    }

    /**
     * Those taking part online, each with whether they opened the link. Nobody checks them in by hand.
     *
     * @return list<array{id: int, name: string, opened: bool}>
     */
    public static function online(Event $event): array
    {
        $ids = self::onlineIds($event);
        $opened = DB::table('event_joins')->where('event_id', $event->id)->whereIn('user_id', $ids)->pluck('user_id')->all();

        return User::whereIn('id', $ids)->get(['id', 'name'])->sortBy(fn (User $user) => mb_strtolower($user->name))
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'opened' => in_array($user->id, $opened, true)])->values()->all();
    }

    /** @return list<int> people taking part online who opened the link: they count as present */
    public static function onlineAttended(Event $event): array
    {
        $ids = self::onlineIds($event);

        return $ids === [] ? [] : DB::table('event_joins')->where('event_id', $event->id)->whereIn('user_id', $ids)->pluck('user_id')->all();
    }

    /**
     * One person's own record, newest first. The event's page is linked only while they can still open it.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function history(User $user): array
    {
        $ids = EventCheckin::where('user_id', $user->id)->pluck('event_id')
            ->merge(DB::table('event_joins')->where('user_id', $user->id)->whereIn('event_id', EventResponse::where('user_id', $user->id)->where('answer', 'going')->where('mode', 'online')->select('event_id'))->pluck('event_id'))->unique();

        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('group')->whereIn('id', $ids)->orderByDesc('start_at')->limit(200)->get()
            ->map(fn (Event $event) => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'when' => GroupEvents::when($event),
                'group' => $event->group?->name,
                'slug' => $event->group?->membershipFor($user) !== null && $event->group->visibleTo($user) ? $event->group->slug : null,
            ])->all();
    }

    /**
     * People put on the list by name, and those who came to the door.
     *
     * @return list<array{id: int, name: string, walkIn: bool, present: bool}>
     */
    public static function added(Event $event): array
    {
        return $event->addedGuests()->orderBy('id')->get()
            ->map(fn ($guest) => ['id' => $guest->id, 'name' => $guest->name, 'walkIn' => $guest->walk_in, 'present' => $guest->checked_in_at !== null])->all();
    }

    /** Six digits, read out or shown at the door. */
    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** A new code for this event, replacing the one in use. */
    public static function renewCode(Event $event): void
    {
        $event->settings?->update(['check_in_code' => self::newCode()]);
    }

    private static function codeKey(Event $event, User $user): string
    {
        return "check-in-code:{$event->id}:{$user->id}";
    }

    /** Five wrong codes pause this person's tries for this event for ten minutes. */
    public static function codePaused(Event $event, User $user): bool
    {
        return RateLimiter::tooManyAttempts(self::codeKey($event, $user), 5);
    }

    /** What the member is told when the code was wrong or they are paused: 'wrong', 'paused' or 'ok'. */
    public static function codeFrom(Event $event, User $user, ?string $given): string
    {
        $settings = $event->settings;
        if (! $settings?->require_code || blank($settings->check_in_code)) {
            return 'ok';
        }
        if (self::codePaused($event, $user)) {
            return 'paused';
        }
        if (is_string($given) && hash_equals($settings->check_in_code, trim($given))) {
            RateLimiter::clear(self::codeKey($event, $user));

            return 'ok';
        }
        RateLimiter::hit(self::codeKey($event, $user), 600);

        return 'wrong';
    }

    /** A member going to the event marks themselves present, where the event allows it. */
    public static function checkInSelf(Event $event, User $user): bool
    {
        $going = $event->responses()->where('user_id', $user->id)->where('answer', 'going')->exists();
        if (! $event->settings?->self_check_in || ! $going || ! self::isOpen($event)) {
            return false;
        }
        EventCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id], ['checked_by' => null, 'used_code' => (bool) $event->settings?->require_code]);

        return true;
    }

    /**
     * A member marks themselves present, giving the code where the event asks for one.
     *
     * @return string 'ok', 'refused' (not allowed or not open), 'wrong' or 'paused'
     */
    public static function trySelf(Event $event, User $user, ?string $code): string
    {
        $going = $event->responses()->where('user_id', $user->id)->where('answer', 'going')->exists();
        if (! $event->settings?->self_check_in || ! $going || ! self::isOpen($event) || in_array($user->id, self::onlineIds($event), true)) {
            return 'refused';
        }
        if (EventCheckin::where('event_id', $event->id)->where('user_id', $user->id)->exists()) {
            return 'ok';
        }
        $code = self::codeFrom($event, $user, $code);

        return $code === 'ok' && self::checkInSelf($event, $user) ? 'ok' : ($code === 'ok' ? 'refused' : $code);
    }

    /** One of the guests a member named, checked in or out; the member is not changed. */
    public static function markGuest(Event $event, int $userId, int $position, bool $present, User $by): bool
    {
        $named = $event->responses()->where('user_id', $userId)->where('answer', 'going')->value('guests');
        if (! $event->settings?->guest_check_in || $named === null || ! array_key_exists($position, $named)) {
            return false;
        }
        $present
            ? EventGuestCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $userId, 'position' => $position], ['checked_by' => $by->id])
            : EventGuestCheckin::where(['event_id' => $event->id, 'user_id' => $userId, 'position' => $position])->delete();

        return true;
    }

    public static function markAdded(Event $event, int $guestId, bool $present, User $by): bool
    {
        return $event->addedGuests()->whereKey($guestId)->update(
            $present ? ['checked_in_at' => now(), 'checked_by' => $by->id] : ['checked_in_at' => null, 'checked_by' => null],
        ) > 0;
    }

    /** Someone who came to the door: put on the list and marked present. */
    public static function walkIn(Event $event, User $by, string $name): void
    {
        $guest = EventGuests::add($event, $by, $name, true);
        $guest?->update(['checked_in_at' => now(), 'checked_by' => $by->id]);
    }

    /**
     * Everyone who answered going, with the guests they named where guests are checked in one by one, and everyone
     * added by name, marked present. Those already recorded keep their record.
     *
     * @return int how many were newly marked
     */
    public static function checkInAll(Event $event, User $by): int
    {
        $new = 0;
        $withGuests = (bool) $event->settings?->guest_check_in;
        $online = self::onlineIds($event);
        foreach ($event->responses()->where('answer', 'going')->whereNotIn('user_id', $online)->get() as $response) {
            $new += EventCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $response->user_id], ['checked_by' => $by->id])->wasRecentlyCreated ? 1 : 0;
            if ($withGuests) {
                foreach (array_keys($response->guests ?? []) as $position) {
                    $new += EventGuestCheckin::firstOrCreate(['event_id' => $event->id, 'user_id' => $response->user_id, 'position' => $position], ['checked_by' => $by->id])->wasRecentlyCreated ? 1 : 0;
                }
            }
        }
        $new += $event->addedGuests()->whereNull('checked_in_at')->update(['checked_in_at' => now(), 'checked_by' => $by->id]);

        return $new;
    }

    /**
     * Who came and who did not, once the event is over and anyone was recorded. For those who run the event only.
     *
     * @return array{present: int, going: int, walkIns: int, absent: list<string>}|null
     */
    public static function summary(Event $event): ?array
    {
        // Someone online who opened the link counts as present.
        $recorded = EventCheckin::where('event_id', $event->id)->pluck('user_id')->merge(self::onlineAttended($event))->unique()->values();
        $added = $event->addedGuests()->get();
        if ($event->lastMoment()->isFuture() || ($recorded->isEmpty() && $added->whereNotNull('checked_in_at')->isEmpty())) {
            return null;
        }
        $going = $event->responses()->where('answer', 'going')->with('user:id,name')->get();
        $guestRows = EventGuestCheckin::where('event_id', $event->id)->count();

        return [
            'present' => $recorded->count() + $guestRows + $added->whereNotNull('checked_in_at')->count(),
            'going' => $going->sum(fn ($response) => 1 + ($event->settings?->guest_check_in ? count($response->guests ?? []) : 0)) + $added->where('walk_in', false)->count(),
            'walkIns' => $added->where('walk_in', true)->count(),
            'absent' => $going->reject(fn ($response) => $recorded->contains($response->user_id))
                ->map(fn ($response) => $response->user->name)->sort()->values()->all(),
        ];
    }
}
