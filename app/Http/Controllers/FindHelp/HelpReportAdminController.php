<?php

namespace App\Http\Controllers\FindHelp;

use App\Http\Controllers\Controller;
use App\Models\HelpReport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: what visitors said was wrong on a Find Help listing. Marking one handled records who and when; nothing is deleted. */
class HelpReportAdminController extends Controller
{
    private const STATUSES = ['open' => 'Open', 'handled' => 'Handled', 'all' => 'All'];

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'open';
        $reports = HelpReport::with('resource:id,name,source_id,slug')
            ->when($status !== 'all', fn ($b) => $b->where('status', $status))
            ->orderBy($status === 'handled' ? 'handled_on' : 'created_at', $status === 'handled' ? 'desc' : 'asc')
            ->limit(200)->get();
        $names = User::whereIn('id', $reports->pluck('handled_by')->filter())->pluck('name', 'id');

        return Inertia::render('find-help-admin/reports', [
            'reports' => $reports->map(fn (HelpReport $r) => [
                'id' => $r->id,
                'resource_id' => $r->help_resource_id,
                'resource' => $r->resource?->name ?? 'A removed record',
                'source_id' => $r->resource?->source_id,
                'kind' => HelpReport::KINDS[$r->kind] ?? $r->kind,
                'description' => $r->description,
                'received' => $r->created_at?->format('M j, Y'),
                'handled' => $r->status === 'handled',
                'handled_label' => $r->status === 'handled' ? 'Handled'.($r->handled_on ? ' on '.$r->handled_on->format('M j, Y') : '').($r->handled_by && isset($names[$r->handled_by]) ? ' by '.$names[$r->handled_by] : '') : null,
            ])->values(),
            'choices' => ['status' => $status],
            'statuses' => self::STATUSES,
            'counts' => ['open' => HelpReport::where('status', 'open')->count(), 'handled' => HelpReport::where('status', 'handled')->count()],
        ]);
    }

    public function handled(Request $request, HelpReport $report): RedirectResponse
    {
        $report->update(['status' => 'handled', 'handled_on' => now()->toDateString(), 'handled_by' => $request->user()->id]);

        return back()->with('success', 'Marked as handled.');
    }
}
