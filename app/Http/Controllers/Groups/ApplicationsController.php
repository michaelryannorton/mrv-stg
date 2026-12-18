<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Support\Groups\Applications;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The requests to join a group, for those who decide on them: the owner, co-organizers and moderators. They read the
 * answers while a request waits, and approve or decline one at a time or many at once. There is no limit on how many
 * wait or on how many are decided together; the screen sends them a batch at a time.
 */
class ApplicationsController extends Controller
{
    public const PER_PAGE = 50;

    /** The most one request may decide, so that a batch does not outlast the time a request has. */
    public const BATCH = 100;

    public function index(Request $request, CommunityGroup $group): Response
    {
        $this->authorizeDecider($request, $group);

        $waiting = $group->applications()->where('status', GroupApplication::PENDING);
        $page = (clone $waiting)->with('user:id,name')->orderBy('created_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        // Whether a person was in the group before, with the date and without the reason.
        $before = $group->memberships()->whereIn('user_id', $page->pluck('user_id')->filter())->whereIn('status', ['left', 'removed'])->get()->keyBy('user_id');

        return Inertia::render('groups/applications', [
            'slug' => $group->slug,
            'name' => $group->name,
            'total' => $page->total(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'ids' => (clone $waiting)->orderBy('created_at')->orderBy('id')->pluck('id'),
            'messageMost' => Applications::MESSAGE_LENGTH,
            'batch' => 50,
            'requests' => $page->getCollection()->map(fn (GroupApplication $application) => [
                'id' => $application->id,
                'name' => $application->user?->name,
                'sentAt' => $application->created_at->toIso8601String(),
                'changedAt' => $application->last_changed_at?->toIso8601String(),
                'note' => $application->note,
                'rulesAgreed' => $application->rules_agreed_at !== null,
                // What was answered, while the request waits.
                'answers' => $application->answers_hidden_at === null
                    ? array_map(fn (array $answer) => ['question' => $answer['question'], 'answer' => $answer['answer']], $application->answers ?? [])
                    : [],
                'before' => ($was = $before->get($application->user_id)) ? ['status' => $was->status, 'at' => $was->ended_at?->toIso8601String()] : null,
            ])->values(),
        ]);
    }

    public function approve(Request $request, CommunityGroup $group): JsonResponse|RedirectResponse
    {
        $this->authorizeDecider($request, $group);
        $requests = $this->selected($request, $group);

        $done = $skipped = 0;
        foreach ($requests as $application) {
            Applications::approve($application, $request->user(), $requests->count() > 1) === Applications::APPROVED ? $done++ : $skipped++;
        }

        return $this->answer($request, $group, $done, $skipped, 'approved');
    }

    public function decline(Request $request, CommunityGroup $group): JsonResponse|RedirectResponse
    {
        $this->authorizeDecider($request, $group);
        $message = $request->validate(['message' => 'nullable|string|max:'.Applications::MESSAGE_LENGTH])['message'] ?? null;
        $requests = $this->selected($request, $group);

        $done = $skipped = 0;
        foreach ($requests as $application) {
            Applications::decline($application, $request->user(), $message, $requests->count() > 1) === Applications::DECLINED ? $done++ : $skipped++;
        }

        return $this->answer($request, $group, $done, $skipped, 'declined');
    }

    /** The waiting requests of this group among those the screen sent. */
    private function selected(Request $request, CommunityGroup $group)
    {
        $ids = $request->validate(['ids' => 'required|array|min:1|max:'.self::BATCH, 'ids.*' => 'integer'])['ids'];

        return $group->applications()->where('status', GroupApplication::PENDING)->whereIn('id', $ids)->orderBy('id')->get();
    }

    private function answer(Request $request, CommunityGroup $group, int $done, int $skipped, string $what): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['done' => $done, 'skipped' => $skipped, 'waiting' => Applications::waiting($group)]);
        }
        $line = trans_choice("groups.done.applications_{$what}", $done, ['count' => $done]).($skipped > 0 ? ' '.trans_choice('groups.done.applications_skipped', $skipped, ['count' => $skipped]) : '');

        return redirect()->route('groups.applications.index', $group->slug)->with('success', $line);
    }

    private function authorizeDecider(Request $request, CommunityGroup $group): void
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupRules::for($group, $user)->decidesJoins(), 403);
    }
}
