<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GroupApplication;
use App\Models\ModerationLog;
use App\Support\Groups\ApplicationStats;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrators' view of requests to join: how often people ask the same group again, how fast leaders decide, and
 * one request at a time for a dispute. The charts and tables show no answers. The answers of one request are shown
 * only on their own screen, and each time that screen is opened it is written to the group's moderation record.
 */
class GroupApplicationsController extends Controller
{
    public function index(Request $request): Response
    {
        $period = in_array($request->query('period'), ApplicationStats::PERIODS, true) ? $request->query('period') : '30';
        $since = ApplicationStats::since($period);

        return Inertia::render('admin/groups/applications', [
            'period' => $period,
            'reapplies' => ApplicationStats::reapplies($since),
            'speed' => ApplicationStats::speed($since),
            'recent' => ApplicationStats::recent($since),
        ]);
    }

    /** One request and what happened to it, without its answers. */
    public function show(GroupApplication $application): Response
    {
        $application->load(['user:id,name', 'group:id,name,slug']);
        $others = GroupApplication::where('community_group_id', $application->community_group_id)->where('user_id', $application->user_id)
            ->whereNotNull('user_id')->orderBy('created_at')->orderBy('id')->get(['id', 'status', 'created_at', 'decided_at']);

        return Inertia::render('admin/groups/application', [
            'application' => [
                'id' => $application->id,
                'user' => $application->user?->name,
                'group' => ['name' => $application->group->name, 'slug' => $application->group->slug],
                'status' => $application->status,
                'asked' => $application->created_at->toIso8601String(),
                'decided' => $application->decided_at?->toIso8601String(),
                'answersHidden' => $application->answers_hidden_at !== null,
                'hasAnswers' => $application->answers !== null && $application->answers !== [],
                'hasNote' => filled($application->note),
                'hasDeclineMessage' => filled($application->decline_message),
            ],
            'events' => $application->events()->orderBy('id')->with('actor:id,name')->get()->map(fn ($event) => [
                'kind' => $event->kind,
                'at' => $event->created_at->toIso8601String(),
                'by' => $event->actor?->name,
                'batch' => (bool) $event->batch,
            ])->all(),
            'others' => $others->map(fn (GroupApplication $row) => [
                'id' => $row->id,
                'status' => $row->status,
                'asked' => $row->created_at->toIso8601String(),
                'decided' => $row->decided_at?->toIso8601String(),
                'current' => $row->id === $application->id,
            ])->all(),
        ]);
    }

    /** The answers, the note and the decline message of one request. Opening this screen is the read, and is logged. */
    public function answers(Request $request, GroupApplication $application): Response
    {
        ModerationLog::record('application_record_read', $application->group, $request->user(), $application->user_id, "request {$application->id}");
        $application->load(['user:id,name', 'group:id,name']);

        return Inertia::render('admin/groups/application-answers', [
            'application' => [
                'id' => $application->id,
                'user' => $application->user?->name,
                'group' => $application->group->name,
                'status' => $application->status,
                'answersHidden' => $application->answers_hidden_at !== null,
                'note' => $application->note,
                'declineMessage' => $application->decline_message,
                'answers' => array_map(fn (array $answer) => ['question' => $answer['question'], 'answer' => $answer['answer']], $application->answers ?? []),
            ],
        ]);
    }
}
