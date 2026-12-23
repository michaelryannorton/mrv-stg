<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\EventResponse;
use Illuminate\Support\Str;

/**
 * Kinds of place at an event, each with its own limit besides the event's total: adult, child, volunteer. A person
 * chooses one for themselves and for each guest. All are free: the site is not used to sell anything.
 *
 * A party's needs are counted as places by kind; a party fits when every kind it needs has room, and the total does.
 */
class EventAdmissions
{
    public const MOST = 6;

    /** The key under which an online place is counted. It is not a kind of place and no event can name one this way. */
    public const ONLINE = '@online';

    /** Does the event offer an online place as well as the room? It needs an online link. */
    public static function hybrid(Event $event): bool
    {
        return (bool) $event->settings?->online_option && filled($event->join_url);
    }

    /** @return array<string, mixed> for the event form */
    public static function rules(): array
    {
        return [
            'admissions' => ['nullable', 'array', 'list', 'max:'.self::MOST],
            'admissions.*.id' => ['nullable', 'string', 'alpha_num', 'max:8'],
            'admissions.*.name' => 'required|string|max:40|distinct:ignore_case',
            'admissions.*.capacity' => 'nullable|integer|min:1|max:1000',
            'admissions.*.members_only' => 'nullable|boolean',
        ];
    }

    /**
     * What is kept: each kind has a name and may have a limit; a kind that was there keeps its identity.
     *
     * @return list<array{id: string, name: string, capacity: int|null, members_only: bool}>|null
     */
    public static function clean(?array $types): ?array
    {
        $kept = [];
        foreach ($types ?? [] as $type) {
            $id = filled($type['id'] ?? null) ? (string) $type['id'] : Str::lower(Str::random(6));
            $kept[] = ['id' => $id, 'name' => trim((string) $type['name']), 'capacity' => blank($type['capacity'] ?? null) ? null : (int) $type['capacity'], 'members_only' => (bool) ($type['members_only'] ?? false)];
        }

        return $kept === [] ? null : $kept;
    }

    /** @return list<array{id: string, name: string, capacity: int|null, members_only?: bool}> */
    public static function of(Event $event): array
    {
        return $event->settings?->admissions ?? [];
    }

    public static function has(Event $event, ?string $id): bool
    {
        return $id !== null && collect(self::of($event))->contains('id', $id);
    }

    /** Is this kind for members of the group only? A kind written before the choice existed is for anyone. */
    public static function membersOnly(Event $event, ?string $id): bool
    {
        return (bool) (collect(self::of($event))->firstWhere('id', $id)['members_only'] ?? false);
    }

    /** May a person take this kind of place? A place for members is taken only by a member, and never for a guest. */
    public static function allows(Event $event, ?string $id, bool $member): bool
    {
        return self::has($event, $id) && ($member || ! self::membersOnly($event, $id));
    }

    /** Has the event kinds of place, and are all of them for members? Then a person outside the group has no place to take. */
    public static function onlyForMembers(Event $event): bool
    {
        $kinds = self::of($event);

        return $kinds !== [] && collect($kinds)->every(fn (array $kind) => ($kind['members_only'] ?? false) === true);
    }

    public static function name(Event $event, ?string $id): ?string
    {
        return collect(self::of($event))->firstWhere('id', $id)['name'] ?? null;
    }

    /**
     * Places by kind for a person and the people they bring. A guest with no kind of their own takes the person's.
     *
     * @param  list<string>|null  $guests
     * @param  list<string|null>|null  $guestKinds
     * @return array<string, int> by kind, with the empty string for no kind
     */
    public static function needs(?string $admission, ?array $guests, ?array $guestKinds): array
    {
        $needs = [$admission ?? '' => 1];
        foreach (array_keys($guests ?? []) as $position) {
            $kind = ($guestKinds[$position] ?? null) ?: $admission;
            $needs[$kind ?? ''] = ($needs[$kind ?? ''] ?? 0) + 1;
        }

        return $needs;
    }

    /**
     * What an answer needs, as needs() says, less the person's own place when they host the event: hosts do not count against the limit.
     *
     * @param  list<string|null>|null  $guestKinds
     * @return array<string, int>
     */
    public static function needsOf(Event $event, int $userId, ?string $admission, ?array $guests, ?array $guestKinds, string $mode = 'in_person'): array
    {
        // An online place is one place, with no guests and no kind of place.
        $online = $mode === 'online' && self::hybrid($event);
        $needs = $online ? [self::ONLINE => 1] : self::needs($admission, $guests, $guestKinds);
        if (EventHosts::isHost($event, $userId)) {
            $own = $online ? self::ONLINE : ($admission ?? '');
            $needs[$own]--;
            if ($needs[$own] === 0) {
                unset($needs[$own]);
            }
        }

        return $needs;
    }

    /**
     * Places in use: going, those held for people offered them, and those added by name.
     *
     * @return array{total: int, kinds: array<string, int>}
     */
    public static function taken(Event $event, ?EventResponse $ignoring = null): array
    {
        $kinds = [];
        $total = 0;
        $count = function (array $needs) use (&$kinds, &$total) {
            foreach ($needs as $kind => $places) {
                $kinds[$kind] = ($kinds[$kind] ?? 0) + $places;
                // The room's total does not count the online places.
                $total += $kind === self::ONLINE ? 0 : $places;
            }
        };
        $holding = $event->responses()->where(fn ($query) => $query->where('answer', 'going')->orWhere(fn ($held) => $held->where('answer', 'waitlisted')->whereNotNull('offered_at')))
            ->when($ignoring?->exists, fn ($query) => $query->where('id', '!=', $ignoring->id))->get();
        foreach ($holding as $response) {
            $count($response->needs());
        }
        foreach ($event->addedGuests()->get(['admission']) as $guest) {
            $count([$guest->admission ?? '' => 1]);
        }

        return ['total' => $total, 'kinds' => $kinds];
    }

    /**
     * Is there room for these places? Not counting a response that is being changed.
     *
     * @param  array<string, int>  $needs
     */
    public static function fits(Event $event, array $needs, ?EventResponse $ignoring = null): bool
    {
        $capacity = $event->settings?->capacity;
        $taken = self::taken($event, $ignoring);
        $online = $needs[self::ONLINE] ?? 0;
        $room = array_sum($needs) - $online;
        if ($capacity !== null && $capacity < $taken['total'] + $room) {
            return false;
        }
        $onlineLimit = $event->settings?->online_capacity;
        if ($online > 0 && $onlineLimit !== null && ($taken['kinds'][self::ONLINE] ?? 0) + $online > $onlineLimit) {
            return false;
        }
        foreach (self::of($event) as $type) {
            if ($type['capacity'] !== null && ($taken['kinds'][$type['id']] ?? 0) + ($needs[$type['id']] ?? 0) > $type['capacity']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Each kind with the places left, for the person choosing. A person outside the group is shown only the kinds open to them.
     *
     * @return list<array{id: string, name: string, left: int|null, full: bool, membersOnly: bool}>
     */
    public static function status(Event $event, bool $member = true): array
    {
        $taken = self::taken($event);
        $open = array_values(array_filter(self::of($event), fn (array $type) => $member || ! ($type['members_only'] ?? false)));

        return array_map(function (array $type) use ($taken) {
            $left = $type['capacity'] === null ? null : max(0, $type['capacity'] - ($taken['kinds'][$type['id']] ?? 0));

            return ['id' => $type['id'], 'name' => $type['name'], 'left' => $left, 'full' => $left === 0, 'membersOnly' => (bool) ($type['members_only'] ?? false)];
        }, $open);
    }

    /**
     * The places left in the room and online, for an event that offers both; null where it does not.
     *
     * @return array{room: array{left: int|null, full: bool}, online: array{left: int|null, full: bool}}|null
     */
    public static function modes(Event $event): ?array
    {
        if (! self::hybrid($event)) {
            return null;
        }
        $taken = self::taken($event);
        $room = $event->settings?->capacity === null ? null : max(0, $event->settings->capacity - $taken['total']);
        $online = $event->settings?->online_capacity === null ? null : max(0, $event->settings->online_capacity - ($taken['kinds'][self::ONLINE] ?? 0));

        return ['room' => ['left' => $room, 'full' => $room === 0], 'online' => ['left' => $online, 'full' => $online === 0]];
    }

    /**
     * What a change adds to the places a person already holds, by kind.
     *
     * @param  array<string, int>  $new
     * @param  array<string, int>  $old
     * @return array<string, int>
     */
    public static function added(array $new, array $old): array
    {
        $added = [];
        foreach ($new as $kind => $places) {
            if ($places > ($old[$kind] ?? 0)) {
                $added[$kind] = $places - ($old[$kind] ?? 0);
            }
        }

        return $added;
    }
}
