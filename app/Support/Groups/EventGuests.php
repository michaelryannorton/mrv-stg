<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\EventGuest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * People a leader or host puts on an event's list by name: someone who does not use the site, or who came to the door.
 * They take a place like anyone else. Only a name is kept, and it is deleted ninety days after the event.
 */
class EventGuests
{
    public const KEEP_DAYS = 90;

    /** @return EventGuest|null null when there is no room, and nothing was added; a person at the door is always let in */
    public static function add(Event $event, User $by, string $name, bool $walkIn = false, ?string $admission = null): ?EventGuest
    {
        return DB::transaction(function () use ($event, $by, $name, $walkIn, $admission) {
            Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereKey($event->id)->lockForUpdate()->first();
            $admission = EventAdmissions::has($event, $admission) ? $admission : null;
            if (! $walkIn && ! EventAdmissions::fits($event, [$admission ?? '' => 1])) {
                return null;
            }

            return $event->addedGuests()->create([
                'name' => mb_substr(trim($name), 0, 80),
                'walk_in' => $walkIn,
                'admission' => $admission,
                'added_by' => $by->id,
            ]);
        });
    }

    public static function remove(Event $event, EventGuest $guest): void
    {
        DB::transaction(function () use ($event, $guest) {
            Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereKey($event->id)->lockForUpdate()->first();
            $guest->delete();
            EventResponses::moveUp($event);
        });
    }

    /** Deletes the names of events that ended long ago. */
    public static function purge(): int
    {
        $old = Event::withoutGlobalScope(Event::PUBLIC_ONLY)
            ->whereNotNull('community_group_id')
            ->whereRaw('COALESCE(end_at, start_at) < ?', [now()->subDays(self::KEEP_DAYS)])
            ->whereHas('addedGuests')
            ->pluck('id');

        return EventGuest::whereIn('event_id', $old)->delete();
    }
}
