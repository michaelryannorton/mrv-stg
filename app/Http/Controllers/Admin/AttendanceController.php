<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventAttendanceMark;
use App\Models\EventAttendanceNote;
use App\Models\ModerationLog;
use App\Support\Groups\GroupEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the people who ran events noted about who came. Administrators only: no group leader, host or member sees a
 * mark, a count or this screen. The notes are for seeing how engagement is going, and are removed by hand.
 */
class AttendanceController extends Controller
{
    private const DEFAULT_DAYS = 90;

    public function index(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $rows = $this->rows($from, $to);

        return Inertia::render('admin/attendance/index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'groups' => $rows->groupBy('groupId')->map(fn (Collection $set) => ['groupId' => $set[0]['groupId'], 'group' => $set[0]['group'], ...$this->sum($set)])
                ->sortBy(fn (array $row) => mb_strtolower((string) $row['group']))->values(),
            'months' => $rows->groupBy('month')->map(fn (Collection $set, string $month) => ['month' => $month, ...$this->sum($set)])->sortKeys()->values(),
            'events' => $rows->sortByDesc('startsAt')->map(fn (array $row) => collect($row)->except('startsAt', 'month')->all())->values(),
            'total' => $this->sum($rows),
        ]);
    }

    /** One event: the people marked, by name. */
    public function show(int $event): Response
    {
        $event = Event::withoutGlobalScopes()->findOrFail($event);
        $note = EventAttendanceNote::with('event.group:id,name')->where('event_id', $event->id)->firstOrFail();
        $marks = EventAttendanceMark::with('user:id,name')->where('event_id', $event->id)->get();

        return Inertia::render('admin/attendance/show', [
            'event' => ['id' => $event->id, 'title' => $note->event->title, 'group' => $note->event->group?->name, 'when' => GroupEvents::when($note->event)],
            'noted' => $note->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('lll'),
            'others' => $note->others_came,
            'came' => $this->names($marks, true),
            'did_not_come' => $this->names($marks, false),
        ]);
    }

    /** Counts by event, no names. */
    public function eventsCsv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->rows($from, $to)->sortBy('startsAt');

        return $this->csv('attendance-by-event.csv', ['Date', 'Group', 'Event', 'Said Going', 'Came', 'Did not come', 'Others who came', 'Share who came'],
            $rows->map(fn (array $row) => [$row['date'], $row['group'], $row['title'], $row['going'], $row['came'], $row['notCame'], $row['others'], $row['share']]));
    }

    /** Who was marked, by name. */
    public function marksCsv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $marks = EventAttendanceMark::with(['user:id,name', 'event' => fn ($q) => $q->withoutGlobalScopes()->with('group:id,name')])
            ->whereHas('event', fn ($q) => $q->withoutGlobalScopes()->whereBetween('start_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]))
            ->orderBy('event_id')->get();

        return $this->csv('attendance-marks.csv', ['Date', 'Group', 'Event', 'Person', 'Came'],
            $marks->map(fn (EventAttendanceMark $mark) => [
                $mark->event->start_at->copy()->setTimezone(GroupEvents::ZONE)->toDateString(), $mark->event->group?->name, $mark->event->title,
                $mark->user?->name ?? 'Deleted account', $mark->came ? 'yes' : 'no',
            ]));
    }

    public function destroyEvent(Request $request, int $event): RedirectResponse
    {
        $event = Event::withoutGlobalScopes()->findOrFail($event);
        abort_unless(EventAttendanceNote::where('event_id', $event->id)->exists(), 404);
        $this->forget(collect([$event->id]));
        // Not filed under the group, so that no group's own log shows that attendance is kept.
        ModerationLog::record('attendance_deleted', null, $request->user(), null, $event->title);

        return redirect()->route('admin.attendance.index')->with('success', 'The notes for this event were deleted.');
    }

    public function destroyGroup(Request $request, int $group): RedirectResponse
    {
        $group = CommunityGroup::findOrFail($group);
        $ids = EventAttendanceNote::whereIn('event_id', Event::withoutGlobalScopes()->where('community_group_id', $group->id)->select('id'))->pluck('event_id');
        $this->forget($ids);
        ModerationLog::record('attendance_deleted', null, $request->user(), null, "{$group->name}: {$ids->count()} events");

        return redirect()->route('admin.attendance.index')->with('success', "The notes for {$group->name} were deleted.");
    }

    /** @param  Collection<int, int>  $eventIds */
    private function forget(Collection $eventIds): void
    {
        EventAttendanceMark::whereIn('event_id', $eventIds)->delete();
        EventAttendanceNote::whereIn('event_id', $eventIds)->delete();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now(GroupEvents::ZONE);
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(self::DEFAULT_DAYS);

        return [$from->startOfDay(), $to->endOfDay()];
    }

    /** @return Collection<int, array<string, mixed>> one row for each event noted whose start falls in the range */
    private function rows(Carbon $from, Carbon $to): Collection
    {
        $notes = EventAttendanceNote::with(['event' => fn ($q) => $q->withoutGlobalScopes()->with('group:id,name')])
            ->whereHas('event', fn ($q) => $q->withoutGlobalScopes()->whereBetween('start_at', [$from->copy()->utc(), $to->copy()->utc()]))->get();
        $marks = EventAttendanceMark::selectRaw('event_id, count(*) as total, sum(case when came then 1 else 0 end) as came_count')
            ->whereIn('event_id', $notes->pluck('event_id'))->groupBy('event_id')->get()->keyBy('event_id');

        return $notes->map(function (EventAttendanceNote $note) use ($marks) {
            $event = $note->event;
            $going = (int) ($marks[$note->event_id]->total ?? 0);
            $came = (int) ($marks[$note->event_id]->came_count ?? 0);
            $local = $event->start_at->copy()->setTimezone(GroupEvents::ZONE);

            return [
                'id' => $event->id, 'groupId' => $event->community_group_id, 'group' => $event->group?->name, 'title' => $event->title,
                'date' => $local->toDateString(), 'month' => $local->format('Y-m'), 'startsAt' => $event->start_at->timestamp,
                'going' => $going, 'came' => $came, 'notCame' => $going - $came, 'others' => (int) $note->others_came,
                'share' => $going === 0 ? null : round($came / $going * 100),
            ];
        })->values();
    }

    /** @return array<string, mixed> */
    private function sum(Collection $rows): array
    {
        $going = $rows->sum('going');
        $came = $rows->sum('came');

        return [
            'events' => $rows->count(), 'going' => $going, 'came' => $came, 'notCame' => $going - $came, 'others' => $rows->sum('others'),
            'share' => $going === 0 ? null : round($came / $going * 100),
        ];
    }

    /** @return list<string> */
    private function names(Collection $marks, bool $came): array
    {
        return $marks->where('came', $came)->map(fn (EventAttendanceMark $mark) => $mark->user?->name ?? 'Deleted account')->sort()->values()->all();
    }

    /** @param  iterable<array<int, mixed>>  $rows */
    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $header);
            foreach ($rows as $row) {
                // A cell that starts like a formula is read as text, not run, by a spreadsheet.
                fputcsv($out, array_map(fn ($cell) => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell, $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
