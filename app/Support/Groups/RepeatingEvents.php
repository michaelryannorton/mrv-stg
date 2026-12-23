<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupEventSeries;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A group's repeating events. Dates are made a few months ahead, each an event of its own with its own answers, and a
 * daily step makes more as time passes. A change applies to one date, or to it and the later ones; a date changed on
 * its own is left as it was by later changes to the rest.
 */
class RepeatingEvents
{
    private const DAYS_AHEAD = 90;

    /** A guard against a mistake making dates without end. */
    private const MOST_AT_ONCE = 30;

    /** The date at a place in the series, counting from the anchor. Calendar dates, so a clock change does not move the time. */
    public static function dateAt(string $frequency, CarbonImmutable $anchor, int $steps): CarbonImmutable
    {
        return match ($frequency) {
            'weekly' => $anchor->addWeeks($steps),
            'fortnightly' => $anchor->addWeeks(2 * $steps),
            'monthly_date' => $anchor->addMonthsNoOverflow($steps),
            'monthly_weekday' => self::sameWeekday($anchor, $anchor->startOfMonth()->addMonths($steps)),
        };
    }

    /** The second Thursday, say, of another month. A fifth one, which most months lack, means the last. */
    private static function sameWeekday(CarbonImmutable $anchor, CarbonImmutable $month): CarbonImmutable
    {
        $which = intdiv($anchor->day - 1, 7) + 1;
        if ($which === 5) {
            $last = $month->endOfMonth()->startOfDay();

            return $last->subDays(($last->dayOfWeek - $anchor->dayOfWeek + 7) % 7);
        }

        return $month->addDays(($anchor->dayOfWeek - $month->dayOfWeek + 7) % 7 + 7 * ($which - 1));
    }

    /** Makes the series and its first dates. Returns the first. */
    public static function create(CommunityGroup $group, User $actor, array $data): Event
    {
        return DB::transaction(function () use ($group, $actor, $data) {
            $series = GroupEventSeries::create([
                'community_group_id' => $group->id,
                'created_by' => $actor->id,
                'frequency' => $data['repeat'],
                'anchor_date' => $data['date'],
                'until' => $data['until'] ?? null,
                'details' => self::details($data),
            ]);
            // The first date is made however far off it is.
            $first = self::make($series, $group, $actor, CarbonImmutable::parse($data['date']), 0);
            $series->update(['next_index' => 1]);
            self::extend($series);

            return $first;
        });
    }

    /** Makes the dates that have come within reach. @return int how many */
    public static function extend(GroupEventSeries $series): int
    {
        $group = $series->group;
        if ($series->ended_at !== null || $group === null || $group->status === 'archived') {
            return 0;
        }

        $actor = User::find($series->created_by) ?? new User;
        $today = CarbonImmutable::now(GroupEvents::ZONE)->startOfDay();
        $horizon = $today->addDays(self::DAYS_AHEAD)->toDateString();
        $until = $series->until?->toDateString();
        $anchor = CarbonImmutable::parse($series->anchor_date->toDateString());
        $made = 0;

        while ($made < self::MOST_AT_ONCE) {
            $date = self::dateAt($series->frequency, $anchor, $series->next_index - $series->anchor_index);
            if ($date->toDateString() > $horizon || ($until !== null && $date->toDateString() > $until)) {
                break;
            }
            // Dates that passed while nothing ran are not made after the fact.
            if ($date->toDateString() >= $today->toDateString()) {
                self::make($series, $group, $actor, $date, $series->next_index);
                $made++;
            }
            $series->next_index++;
        }
        $series->save();

        return $made;
    }

    public static function extendAll(): void
    {
        GroupEventSeries::with('group')->whereNull('ended_at')->get()->each(fn (GroupEventSeries $series) => self::extend($series));
    }

    private static function make(GroupEventSeries $series, CommunityGroup $group, User $actor, CarbonImmutable $date, int $index): Event
    {
        $data = [...$series->details, 'date' => $date->toDateString()];
        // A group that is no longer open has nothing to show the public.
        if ($group->status !== 'active') {
            $data['audience'] = 'group';
        }
        // A series an editor took down does not come back with its next date.
        $takenDown = $series->events()->orderByDesc('series_index')->value('editorial_status') === 'rejected';

        $event = GroupEvents::save($group, $actor, $data, tell: false);
        $event->forceFill([
            'group_series_id' => $series->id,
            'series_index' => $index,
            ...($takenDown ? ['editorial_status' => 'rejected'] : []),
        ])->save();

        return $event;
    }

    /** What the date being edited, and the later ones, become. */
    public static function changeFollowing(CommunityGroup $group, User $actor, Event $event, array $data): void
    {
        DB::transaction(function () use ($group, $actor, $event, $data) {
            $series = GroupEventSeries::whereKey($event->group_series_id)->lockForUpdate()->firstOrFail();
            $anchor = CarbonImmutable::parse($data['date']);
            $series->fill([
                'anchor_date' => $anchor->toDateString(),
                'anchor_index' => $event->series_index,
                // Left out, the last date stays as it was; sent empty, the series has none.
                'until' => array_key_exists('until', $data) ? $data['until'] : $series->until,
                'details' => self::details($data),
            ])->save();

            $later = $series->events()->where('series_index', '>', $event->series_index)->where('start_at', '>', now())->orderBy('series_index')->get();
            $moved = collect();
            $roomOnly = [];
            $past = collect();
            foreach ($later as $other) {
                $date = self::dateAt($series->frequency, $anchor, $other->series_index - $event->series_index);
                if ($series->until !== null && $date->toDateString() > $series->until->toDateString()) {
                    $past->push($other);

                    continue;
                }
                if ($other->series_exception) {
                    continue;
                }
                // One that was put off keeps waiting for its own date.
                if ($other->status === 'postponed') {
                    continue;
                }
                GroupEvents::save($group, $actor, [
                    ...$series->details,
                    'date' => $date->toDateString(),
                    // What members have seen is never hidden again by a change to the others.
                    'draft' => $other->status === 'draft' && $series->details['draft'],
                ], $other, tell: false);
                if ($other->status === 'scheduled' && GroupEvents::moved($other)) {
                    $moved->push($other);
                    if (! $other->wasChanged(['start_at', 'end_at', 'join_url'])) {
                        $roomOnly[] = $other->id;
                    }
                }
            }

            GroupEvents::save($group, $actor, $data, $event, tell: false);
            $event->forceFill(['series_exception' => false])->save();
            if ($event->status === 'scheduled' && GroupEvents::moved($event)) {
                $moved->prepend($event);
                if (! $event->wasChanged(['start_at', 'end_at', 'join_url'])) {
                    $roomOnly[] = $event->id;
                }
            }
            GroupNotices::queueForSeries($moved, 'changed_series', $actor, $roomOnly);

            // A nearer end date takes away what lies past it; a later one adds.
            self::takeAway($past, $actor);
            if ($past->isNotEmpty()) {
                $series->update(['next_index' => $past->first()->series_index]);
            }
            self::extend($series->refresh());
        });
    }

    /** Stops the series at this date: it and the later ones are cancelled, or removed where nobody had answered. */
    public static function end(Event $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor) {
            $series = GroupEventSeries::whereKey($event->group_series_id)->lockForUpdate()->firstOrFail();
            $series->update(['ended_at' => now()]);

            $later = $series->events()->where('series_index', '>', $event->series_index)->where('start_at', '>', now())->orderBy('series_index')->get();
            // The date the leader chose stays on the page as cancelled, so that people can see that it was.
            $cancelled = collect();
            if ($event->status === 'postponed' || ($event->status === 'scheduled' && $event->start_at->isFuture())) {
                $event->update(['status' => 'cancelled']);
                $cancelled->push($event);
            } elseif ($event->status === 'draft') {
                $event->delete();
            }
            GroupNotices::queueForSeries($cancelled->concat(self::takeAway($later, $actor)), 'cancelled_series', $actor);
        });
    }

    /** @return Collection<int, Event> those cancelled, as distinct from removed */
    private static function takeAway($events, User $actor)
    {
        return $events->filter(function (Event $event) {
            if ($event->status === 'cancelled') {
                return false;
            }
            if (in_array($event->status, ['scheduled', 'postponed'], true) && $event->responses()->whereIn('answer', GroupNotices::TOLD_OF_CHANGES)->exists()) {
                $event->update(['status' => 'cancelled']);

                return true;
            }
            $event->delete();

            return false;
        })->values();
    }

    /** @return array<string, mixed> the form's values that every new date, or an event from a template, takes */
    public static function details(array $data): array
    {
        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'days' => $data['days'] ?? null,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'] ?? null,
            'place' => $data['place'] ?? null,
            'address' => $data['address'] ?? null,
            'join_url' => $data['join_url'] ?? null,
            'signup_url' => $data['signup_url'] ?? null,
            'venue_id' => $data['venue_id'] ?? null,
            'access' => $data['access'] ?? null,
            'ages' => $data['ages'] ?? null,
            'photos' => (bool) ($data['photos'] ?? false),
            ...array_key_exists('category_ids', $data) ? ['category_ids' => $data['category_ids']] : [],
            'audience' => $data['audience'],
            'draft' => (bool) ($data['draft'] ?? false),
            'capacity' => $data['capacity'] ?? null,
            'guest_list' => $data['guest_list'] ?? 'members',
            'hide_location' => (bool) ($data['hide_location'] ?? false),
            'invite_only' => (bool) ($data['invite_only'] ?? false),
            'approval' => (bool) ($data['approval'] ?? false),
            'guest_limit' => $data['guest_limit'] ?? null,
            'opens_days' => $data['opens_days'] ?? null,
            'closes_hours' => $data['closes_hours'] ?? null,
            'questions' => $data['questions'] ?? [],
            'waiver' => $data['waiver'] ?? null,
            'formatted' => (bool) ($data['formatted'] ?? false),
            'self_check_in' => (bool) ($data['self_check_in'] ?? false),
            'require_code' => (bool) ($data['require_code'] ?? false),
            'guest_check_in' => (bool) ($data['guest_check_in'] ?? false),
            'online_option' => (bool) ($data['online_option'] ?? false),
            'online_capacity' => $data['online_capacity'] ?? null,
            // Cleaned here so that the kinds keep one id on every date and through later changes.
            'admissions' => EventAdmissions::clean($data['admissions'] ?? null),
            'guest_questions' => (bool) ($data['guest_questions'] ?? false),
            'waitlist_mode' => $data['waitlist_mode'] ?? 'auto',
            'offer_hours' => $data['offer_hours'] ?? null,
            'outdoors' => (bool) ($data['outdoors'] ?? false),
            'weather_city_id' => $data['weather_city_id'] ?? null,
        ];
    }
}
