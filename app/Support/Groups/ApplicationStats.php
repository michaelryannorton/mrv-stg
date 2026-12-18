<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Models\GroupApplicationEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What administrators see of requests to join: how often the same person asks the same group again, and how fast the
 * leaders decide. Each figure is computed from the rows of requests and their event log, and shows no answer. A week
 * starts on Monday, Pacific time. Nothing here locks anyone out; an administrator reads it and decides what to do.
 */
class ApplicationStats
{
    public const PERIODS = ['30', '90', 'all'];

    /** The most accounts listed. */
    public const MOST_ACCOUNTS = 50;

    /** The most recent requests listed, as a way into one request. */
    public const MOST_RECENT = 25;

    /** Ages of waiting requests, in days: the upper end of each band, and its label. */
    public const BANDS = [[1, 'Under 1 day'], [3, '1 to 3 days'], [7, '3 to 7 days'], [14, '7 to 14 days'], [30, '14 to 30 days'], [null, 'Over 30 days']];

    public static function since(string $period): ?CarbonImmutable
    {
        return in_array($period, ['30', '90'], true) ? CarbonImmutable::now('America/Los_Angeles')->subDays((int) $period)->startOfDay() : null;
    }

    private static function weekOf(CarbonImmutable|\DateTimeInterface $time): string
    {
        return CarbonImmutable::parse($time)->setTimezone('America/Los_Angeles')->startOfWeek()->toDateString();
    }

    /** Every Monday from the one of the first date to this week, so that a week with none shows as 0. */
    private static function weeks(?CarbonImmutable $since): array
    {
        $first = $since ?? (($earliest = GroupApplication::min('created_at')) ? CarbonImmutable::parse($earliest) : CarbonImmutable::now());
        $week = CarbonImmutable::parse(self::weekOf($first), 'America/Los_Angeles');
        $last = CarbonImmutable::parse(self::weekOf(CarbonImmutable::now()), 'America/Los_Angeles');
        $weeks = [];
        while ($week <= $last) {
            $weeks[] = $week->toDateString();
            $week = $week->addWeek();
        }

        return $weeks;
    }

    /**
     * Repeats: a person's second or later request to the same group. After a decline: an earlier request of theirs to
     * that group had been declined before this one was made.
     *
     * @return array{weekly: list<array{week: string, repeats: int, afterDecline: int}>, accounts: list<array<string, mixed>>, accountsTotal: int, groups: list<array<string, mixed>>}
     */
    public static function reapplies(?CarbonImmutable $since): array
    {
        $rows = GroupApplication::query()->whereNotNull('user_id')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'community_group_id', 'user_id', 'status', 'created_at', 'decided_at']);

        $before = [];
        $repeats = [];
        foreach ($rows as $row) {
            $pair = $row->community_group_id.':'.$row->user_id;
            $earlier = $before[$pair] ?? [];
            if ($earlier !== [] && ($since === null || $row->created_at >= $since)) {
                $repeats[] = [
                    'row' => $row,
                    'afterDecline' => collect($earlier)->contains(fn (GroupApplication $was) => $was->status === 'declined' && $was->decided_at !== null && $was->decided_at <= $row->created_at),
                ];
            }
            $before[$pair][] = $row;
        }

        $weekly = collect(self::weeks($since))->mapWithKeys(fn (string $week) => [$week => ['week' => $week, 'repeats' => 0, 'afterDecline' => 0]])->all();
        foreach ($repeats as $repeat) {
            $week = self::weekOf($repeat['row']->created_at);
            if (isset($weekly[$week])) {
                $weekly[$week]['repeats']++;
                $weekly[$week]['afterDecline'] += $repeat['afterDecline'] ? 1 : 0;
            }
        }

        $names = User::whereIn('id', collect($repeats)->pluck('row.user_id')->unique())->pluck('name', 'id');
        $groupNames = CommunityGroup::pluck('name', 'id');
        $accounts = collect($repeats)->groupBy(fn (array $repeat) => $repeat['row']->community_group_id.':'.$repeat['row']->user_id)
            ->map(function (Collection $set, string $pair) use ($before, $names, $groupNames) {
                $row = $set->first()['row'];
                $all = $before[$pair];

                return [
                    'user' => $names[$row->user_id] ?? '',
                    'group' => $groupNames[$row->community_group_id] ?? '',
                    'total' => count($all),
                    'repeats' => $set->count(),
                    'afterDecline' => $set->where('afterDecline', true)->count(),
                    'last' => end($all)->created_at->toIso8601String(),
                    'application' => end($all)->id,
                ];
            })
            ->sortBy([['repeats', 'desc'], ['afterDecline', 'desc'], ['user', 'asc']])->values();

        $groups = collect($repeats)->groupBy(fn (array $repeat) => $repeat['row']->community_group_id)
            ->map(fn (Collection $set, $groupId) => [
                'group' => $groupNames[$groupId] ?? '',
                'repeats' => $set->count(),
                'afterDecline' => $set->where('afterDecline', true)->count(),
                'people' => $set->where('afterDecline', true)->pluck('row.user_id')->unique()->count(),
            ])
            ->sortBy([['afterDecline', 'desc'], ['repeats', 'desc'], ['group', 'asc']])->values();

        return [
            'weekly' => array_values($weekly),
            'accounts' => $accounts->take(self::MOST_ACCOUNTS)->all(),
            'accountsTotal' => $accounts->count(),
            'groups' => $groups->all(),
        ];
    }

    /**
     * How long requests wait and how they end. The decision figures are of the requests decided in the period; the
     * waiting figures are of now.
     *
     * @return array{all: array<string, mixed>, groups: list<array<string, mixed>>, weekly: list<array{week: string, received: int}>, ages: list<array{label: string, count: int}>}
     */
    public static function speed(?CarbonImmutable $since): array
    {
        $now = CarbonImmutable::now();
        $groupNames = CommunityGroup::pluck('name', 'id');
        $waiting = GroupApplication::where('status', GroupApplication::PENDING)->get(['id', 'community_group_id', 'created_at']);
        $decided = GroupApplication::whereIn('status', ['approved', 'declined'])->whereNotNull('decided_at')
            ->when($since, fn ($query) => $query->where('decided_at', '>=', $since))
            ->get(['id', 'community_group_id', 'status', 'created_at', 'decided_at']);
        $withdrawn = GroupApplicationEvent::where('kind', 'withdrawn')->when($since, fn ($query) => $query->where('created_at', '>=', $since))->get(['community_group_id']);
        $received = GroupApplication::query()->when($since, fn ($query) => $query->where('created_at', '>=', $since))->get(['community_group_id', 'created_at']);

        $figures = function (Collection $waits, Collection $done, Collection $out, Collection $in) use ($now) {
            $hours = $done->map(fn (GroupApplication $row) => $row->created_at->diffInMinutes($row->decided_at) / 60)->sort()->values();
            $middle = $hours->count();
            $oldest = $waits->sortBy('created_at')->first();

            return [
                'waiting' => $waits->count(),
                'oldestDays' => $oldest ? round($oldest->created_at->diffInMinutes($now) / 1440, 1) : null,
                'decided' => $done->count(),
                'approved' => $done->where('status', 'approved')->count(),
                'declined' => $done->where('status', 'declined')->count(),
                'approvedShare' => $middle > 0 ? round(100 * $done->where('status', 'approved')->count() / $middle, 1) : null,
                'declinedShare' => $middle > 0 ? round(100 * $done->where('status', 'declined')->count() / $middle, 1) : null,
                'medianHours' => $middle === 0 ? null : round($middle % 2 === 1 ? $hours[intdiv($middle, 2)] : ($hours[$middle / 2 - 1] + $hours[$middle / 2]) / 2, 1),
                'meanHours' => $middle === 0 ? null : round($hours->avg(), 1),
                'withdrawn' => $out->count(),
                'received' => $in->count(),
            ];
        };

        $ids = $waiting->pluck('community_group_id')->merge($decided->pluck('community_group_id'))->merge($withdrawn->pluck('community_group_id'))->merge($received->pluck('community_group_id'))->unique();
        $groups = $ids->map(fn ($id) => ['group' => $groupNames[$id] ?? '', ...$figures(
            $waiting->where('community_group_id', $id),
            $decided->where('community_group_id', $id),
            $withdrawn->where('community_group_id', $id),
            $received->where('community_group_id', $id),
        )])->sortBy([['waiting', 'desc'], ['group', 'asc']])->values();

        $all = $figures($waiting, $decided, $withdrawn, $received);
        $oldest = $waiting->sortBy('created_at')->first();
        $all['oldestGroup'] = $oldest ? ($groupNames[$oldest->community_group_id] ?? '') : null;

        $weekly = collect(self::weeks($since))->mapWithKeys(fn (string $week) => [$week => ['week' => $week, 'received' => 0]])->all();
        foreach ($received as $row) {
            $week = self::weekOf($row->created_at);
            if (isset($weekly[$week])) {
                $weekly[$week]['received']++;
            }
        }

        $ages = array_map(function (array $band, int $at) use ($waiting, $now) {
            $lower = $at === 0 ? 0 : self::BANDS[$at - 1][0];

            return ['label' => $band[1], 'count' => $waiting->filter(function (GroupApplication $row) use ($band, $lower, $now) {
                $days = $row->created_at->diffInMinutes($now) / 1440;

                return $days >= $lower && ($band[0] === null || $days < $band[0]);
            })->count()];
        }, self::BANDS, array_keys(self::BANDS));

        return ['all' => $all, 'groups' => $groups->all(), 'weekly' => array_values($weekly), 'ages' => $ages];
    }

    /** The newest requests, as a way into one. No answers. */
    public static function recent(?CarbonImmutable $since): array
    {
        return GroupApplication::with(['user:id,name', 'group:id,name'])
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::MOST_RECENT)->get()
            ->map(fn (GroupApplication $row) => [
                'id' => $row->id,
                'user' => $row->user?->name,
                'group' => $row->group?->name,
                'status' => $row->status,
                'asked' => $row->created_at->toIso8601String(),
                'decided' => $row->decided_at?->toIso8601String(),
            ])->all();
    }
}
