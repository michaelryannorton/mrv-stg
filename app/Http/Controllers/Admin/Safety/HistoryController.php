<?php

namespace App\Http\Controllers\Admin\Safety;

use App\Http\Controllers\Controller;
use App\Models\ModerationLog;
use App\Models\SafetyLog;
use App\Support\Groups\GroupEvents;
use App\Support\Safety\SafetyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What was done, by whom, to what: the actions on held items and on the safety settings, and (with source=groups) what
 * leaders and moderators did in their groups. Filters by action, by who did it, by the person it was done to, by group
 * and by date, and a search of the notes. For everyone who may review.
 */
class HistoryController extends Controller
{
    public function index(Request $request): Response
    {
        $source = $request->query('source') === 'groups' ? 'groups' : 'safety';
        $filters = [
            'action' => (string) $request->query('action', ''),
            'who' => trim((string) $request->query('who', '')),
            'person' => trim((string) $request->query('person', '')),
            'group' => (string) $request->query('group', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'q' => trim((string) $request->query('q', '')),
        ];
        $model = $source === 'groups' ? ModerationLog::query() : SafetyLog::query();
        $personColumn = $source === 'groups' ? 'target' : 'person';
        $like = fn (string $text) => '%'.addcslashes($text, '%_\\').'%';
        $day = fn (string $date, bool $end) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            ? Carbon::parse($date, GroupEvents::ZONE)->{$end ? 'endOfDay' : 'startOfDay'}()->utc() : null;

        $entries = $model->with(['actor:id,name', "{$personColumn}:id,name", 'group:id,name'])
            ->when($filters['action'] !== '', fn ($q) => $q->where('action', $filters['action']))
            ->when($filters['who'] !== '', fn ($q) => $q->whereHas('actor', fn ($a) => $a->where('name', 'like', $like($filters['who']))->orWhere('email', 'like', $like($filters['who']))))
            ->when($filters['person'] !== '', fn ($q) => $q->whereHas($personColumn, fn ($a) => $a->where('name', 'like', $like($filters['person']))->orWhere('email', 'like', $like($filters['person']))))
            ->when($filters['group'] !== '', fn ($q) => $q->whereHas('group', fn ($g) => $g->where('name', 'like', $like($filters['group']))))
            ->when($day($filters['from'], false), fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($day($filters['to'], true), fn ($q, $to) => $q->where('created_at', '<=', $to))
            ->when($filters['q'] !== '', fn ($q) => $q->where('note', 'like', $like($filters['q'])))
            ->latest('id')->paginate(50)->withQueryString();

        $labels = $source === 'groups' ? ModerationLog::LABELS : SafetyLog::LABELS;

        return Inertia::render('admin/safety/history', [
            'source' => $source,
            'filters' => $filters,
            'actions' => collect($labels)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'entries' => $entries->getCollection()->map(fn ($entry) => [
                'id' => $entry->id,
                'when' => $entry->created_at->copy()->setTimezone(GroupEvents::ZONE)->format('M j, Y g:i A').' Pacific',
                'action' => $entry->action,
                'what' => $labels[$entry->action] ?? $entry->action,
                'who' => $entry->actor?->name,
                'person' => $entry->{$personColumn}?->name,
                'group' => $entry->group?->name,
                'note' => $entry->note,
                'hold' => $source === 'safety' ? $entry->hold_id : null,
                'restorable' => $source === 'safety' && in_array($entry->action, ['setting_changed', 'setting_reset', 'setting_restored'], true) && isset($entry->meta['before']),
            ])->values(),
            'page' => ['current' => $entries->currentPage(), 'last' => $entries->lastPage(), 'total' => $entries->total(), 'prev' => $entries->previousPageUrl(), 'next' => $entries->nextPageUrl()],
            'canConfigure' => SafetyAccess::configure($request->user()),
        ]);
    }
}
