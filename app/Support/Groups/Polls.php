<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupPollOption;
use App\Models\GroupPollVote;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A poll is part of a topic, so the topic's rules decide who sees it and when it is gone. Totals are shown; who chose
 * what is never sent to a page. The caller has found the topic for this person (see TopicController::find).
 */
class Polls
{
    public const KINDS = ['choice', 'date'];

    public const MIN = 2;

    public const MAX = 10;

    /**
     * @param  array{kind: string, multiple?: bool, options: list<array{label?: string, date?: string, time?: string|null}>}  $poll
     */
    public static function create(GroupTopic $topic, array $poll): void
    {
        $date = $poll['kind'] === 'date';
        $options = collect($poll['options']);
        if ($date) {
            $options = $options->sortBy(fn (array $option) => $option['date'].' '.($option['time'] ?? ''));
        }

        // Any of several dates may suit a person.
        $topic->update(['poll_kind' => $poll['kind'], 'poll_multiple' => $date || ! empty($poll['multiple'])]);
        foreach ($options->values() as $position => $option) {
            $topic->pollOptions()->create([
                'label' => $date ? null : $option['label'],
                'on_date' => $date ? $option['date'] : null,
                'at_time' => $date ? ($option['time'] ?? null) : null,
                'position' => $position,
            ]);
        }
    }

    /** A choice as a person reads it. */
    public static function label(GroupPollOption $option): string
    {
        if ($option->on_date === null) {
            return (string) $option->label;
        }
        $day = $option->on_date->isoFormat('ddd, MMM D, YYYY');

        return $option->at_time === null ? $day : $day.', '.Carbon::createFromFormat('H:i', $option->at_time)->isoFormat('LT');
    }

    /** The topic's text with its choices under it, for a report, a queue of waiting posts, or an appeal. */
    public static function asText(GroupTopic $topic): ?string
    {
        if ($topic->poll_kind === null) {
            return $topic->body;
        }
        $choices = $topic->pollOptions()->get()->map(fn (GroupPollOption $option) => '- '.self::label($option))->implode("\n");

        return trim($topic->body."\n\n".$choices);
    }

    /** Is the vote still open? Closing the topic to replies ends it too. */
    public static function open(GroupTopic $topic): bool
    {
        return $topic->poll_closed_at === null && $topic->closed_at === null && $topic->held_at === null;
    }

    public static function mayEnd(CommunityGroup $group, GroupTopic $topic, User $user): bool
    {
        return $topic->author_id === $user->id || Conversations::moderates($group, $user);
    }

    /**
     * What the topic's page shows, or null for a topic with no poll.
     *
     * @return array<string, mixed>|null
     */
    public static function forViewer(CommunityGroup $group, GroupTopic $topic, User $user, bool $mayPost): ?array
    {
        if ($topic->poll_kind === null) {
            return null;
        }
        $options = $topic->pollOptions()->withCount('votes')->get();
        $votes = GroupPollVote::whereIn('group_poll_option_id', $options->pluck('id'));
        $schedules = $topic->poll_kind === 'date' && $group->status === 'active' && GroupRules::for($group, $user)->createsEvents();

        return [
            'multiple' => $topic->poll_multiple,
            'ended' => $topic->poll_closed_at !== null || $topic->closed_at !== null,
            'voters' => (clone $votes)->distinct()->count('user_id'),
            'mine' => $votes->where('user_id', $user->id)->pluck('group_poll_option_id')->values(),
            'canVote' => $mayPost && self::open($topic),
            // A topic closed to replies is reopened as a topic, not as a poll.
            'canEnd' => $mayPost && $topic->closed_at === null && $topic->held_at === null && self::mayEnd($group, $topic, $user),
            'options' => $options->map(fn (GroupPollOption $option) => [
                'id' => $option->id,
                'label' => self::label($option),
                'votes' => (int) $option->votes_count,
                // A date that has passed cannot be scheduled.
                'scheduleUrl' => $schedules && $option->on_date->toDateString() >= now(GroupEvents::ZONE)->toDateString()
                    ? route('groups.events.create', [$group->slug, 'poll' => $option->id])
                    : null,
            ])->values(),
        ];
    }

    /**
     * Replaces what this person had chosen. An empty list withdraws the vote.
     *
     * @param  list<int>  $chosen  option ids of this topic
     */
    public static function vote(GroupTopic $topic, User $user, array $chosen): void
    {
        DB::transaction(function () use ($topic, $user, $chosen) {
            $all = $topic->pollOptions()->pluck('id');
            GroupPollVote::where('user_id', $user->id)->whereIn('group_poll_option_id', $all)->delete();
            foreach ($all->intersect($chosen) as $option) {
                GroupPollVote::create(['group_poll_option_id' => $option, 'user_id' => $user->id]);
            }
        });
    }

    public static function end(CommunityGroup $group, GroupTopic $topic, User $actor, bool $ended): void
    {
        if (($topic->poll_closed_at !== null) === $ended) {
            return;
        }
        $topic->update(['poll_closed_at' => $ended ? now() : null]);
        // Ending one's own poll is not moderation.
        if ($topic->author_id !== $actor->id) {
            ModerationLog::record($ended ? 'poll_ended' : 'poll_reopened', $group, $actor, $topic->author_id, $topic->title, topicId: $topic->id);
        }
    }

    /**
     * A date-poll choice of this group that this person may read, as the start of a new event.
     *
     * @return array{title: string, date: string, start_time: string}|null
     */
    public static function asEvent(CommunityGroup $group, int $option, User $user): ?array
    {
        $option = GroupPollOption::whereKey($option)->whereNotNull('on_date')->first();
        $topic = $option === null ? null
            : GroupTopic::where('community_group_id', $group->id)->whereNull('removed_at')->whereNull('held_at')->find($option->group_topic_id);
        if ($topic === null || ! Conversations::maySee($group, null, $user)) {
            return null;
        }

        return ['title' => $topic->title, 'date' => $option->on_date->toDateString(), 'start_time' => (string) $option->at_time];
    }
}
