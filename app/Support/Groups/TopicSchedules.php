<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupTopic;
use App\Models\GroupTopicSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Topics written ahead of time that the site posts at their time, once or on a rhythm, and old event conversations it closes. */
class TopicSchedules
{
    public const FREQUENCIES = ['once', 'weekly', 'fortnightly', 'monthly'];

    /** Schedules one group keeps at a time. */
    public const MOST = 10;

    public const FROM_MINUTES = 10;

    public const TO_DAYS = 365;

    /** The moment a leader typed (Pacific time), as a time to post at. It must be ten minutes ahead and within a year. */
    public static function time(string $typed): CarbonImmutable
    {
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $typed, GroupEvents::ZONE)->utc();
        if ($at->lt(now()->addMinutes(self::FROM_MINUTES)->subMinute()) || $at->gt(now()->addDays(self::TO_DAYS))) {
            throw ValidationException::withMessages(['first' => __('groups.refused.schedule_range', ['minutes' => self::FROM_MINUTES])]);
        }

        return $at;
    }

    public static function create(CommunityGroup $group, User $author, array $data): GroupTopicSchedule
    {
        $first = self::time($data['first']);

        return $group->topicSchedules()->create([
            'author_id' => $author->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'tag' => $data['tag'] ?? null,
            'frequency' => $data['frequency'],
            'next_at' => $first,
            'ends_on' => $data['frequency'] === 'once' ? null : ($data['ends_on'] ?? null),
        ]);
    }

    /** The time after this one, or null when the schedule has no more. */
    public static function after(GroupTopicSchedule $schedule, CarbonImmutable $from): ?CarbonImmutable
    {
        $local = $from->setTimezone(GroupEvents::ZONE);
        $next = match ($schedule->frequency) {
            'weekly' => $local->addWeek(),
            'fortnightly' => $local->addWeeks(2),
            'monthly' => $local->addMonthNoOverflow(),
            default => null,
        };
        if ($next === null || ($schedule->ends_on !== null && $next->toDateString() > $schedule->ends_on->toDateString())) {
            return null;
        }

        return $next->utc();
    }

    /**
     * Posts the topics whose time has come. A schedule whose writer no longer moderates the group is stopped. A time
     * missed because the site was down is posted once, not once for each week missed. Returns how many were posted.
     */
    public static function publishDue(): int
    {
        $posted = 0;
        $due = GroupTopicSchedule::with(['group', 'author'])->where('active', true)->where('next_at', '<=', now())->orderBy('next_at')->limit(50)->get();

        foreach ($due as $schedule) {
            $group = $schedule->group;
            if ($group->status === 'archived' || $schedule->author === null || ! Conversations::moderates($group, $schedule->author) || $schedule->author->isSuspended()) {
                $schedule->update(['active' => false]);

                continue;
            }
            if ($group->status !== 'active') {
                continue;
            }

            $topic = Conversations::start($group, null, $schedule->author, ['title' => $schedule->title, 'body' => $schedule->body, 'tag' => $schedule->tag]);
            $posted++;

            $next = self::after($schedule, CarbonImmutable::instance($schedule->next_at));
            while ($next !== null && $next->lte(now())) {
                $next = self::after($schedule, $next);
            }
            $schedule->update(['last_posted_at' => now(), 'next_at' => $next ?? $schedule->next_at, 'active' => $next !== null]);
            unset($topic);
        }

        return $posted;
    }

    /**
     * Closes the conversations of events that ended more than ARCHIVE_DAYS ago. A leader who reopens one is not
     * overruled, because the closing is marked. Returns how many were closed.
     */
    public static function archiveOld(): int
    {
        $ids = GroupTopic::whereNotNull('event_id')->whereNull('closed_at')->whereNull('archived_at')->whereNull('removed_at')->distinct()->pluck('event_id');
        $old = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereIn('id', $ids)->where('start_at', '<', now()->subDays(Conversations::ARCHIVE_DAYS))->get()
            ->filter(fn (Event $event) => $event->lastMoment()->lt(now()->subDays(Conversations::ARCHIVE_DAYS)))->pluck('id');
        if ($old->isEmpty()) {
            return 0;
        }

        return GroupTopic::whereIn('event_id', $old)->whereNull('closed_at')->whereNull('archived_at')->update(['closed_at' => now(), 'archived_at' => now()]);
    }

    /**
     * @return list<array{id: int, title: string, body: string, tag: string|null, frequency: string, next: string, ends: string|null, author: string|null}>
     */
    public static function list(CommunityGroup $group): array
    {
        return $group->topicSchedules()->with('author:id,name')->where('active', true)->orderBy('next_at')->get()->map(fn (GroupTopicSchedule $schedule) => [
            'id' => $schedule->id,
            'title' => $schedule->title,
            'body' => $schedule->body,
            'tag' => $schedule->tag,
            'frequency' => $schedule->frequency,
            'next' => Conversations::when($schedule->next_at),
            'ends' => $schedule->ends_on?->isoFormat('ll'),
            'author' => $schedule->author?->name,
        ])->all();
    }
}
