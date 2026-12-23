<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupQuestion;
use App\Models\Report;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\ModerationLog;
use App\Support\Groups\PublicGroupEvent;
use App\Support\Groups\Questions;
use App\Support\Groups\ReportedItems;
use App\Support\Groups\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Questions from people outside a group to its organizers: asking, and the leaders answering. */
class GroupQuestionController extends Controller
{
    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        $data = $request->validate(['body' => 'required|string|max:1000', 'event' => 'nullable|uuid']);
        $event = null;
        if (! empty($data['event'])) {
            $event = PublicGroupEvent::find($group, $data['event']);
            abort_if($event === null, 404);
        }
        abort_unless(Questions::mayAsk($group, $user, $event), 404);

        if (Questions::ask($group, $user, $data['body'], $event) === null) {
            return back()->with('error', __('groups.refused.too_many_questions'));
        }

        return back()->with('success', __('groups.done.question_sent'));
    }

    public function index(Request $request, CommunityGroup $group): Response
    {
        $this->authorizeLeader($request, $group);
        $questions = GroupQuestion::where('community_group_id', $group->id)->whereNotIn('id', ReportedItems::of($request->user(), 'question'))->with('user:id,name', 'event')
            ->orderByRaw('replied_at is not null')->latest('id')->limit(100)->get();

        return Inertia::render('groups/questions', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'questions' => $questions->map(fn (GroupQuestion $question) => [
                'id' => $question->id,
                'name' => $question->user->name,
                'event' => $question->event?->title,
                'asked' => $question->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                'body' => $question->body,
                'reply' => $question->reply,
            ]),
            'reportCategories' => Report::categoryLabels(),
        ]);
    }

    public function update(Request $request, CommunityGroup $group, GroupQuestion $question): RedirectResponse
    {
        $this->authorizeLeader($request, $group);
        abort_unless($question->community_group_id === $group->id, 404);
        abort_if($question->reply !== null, 403);
        Questions::answer($question, $request->user(), $request->validate(['reply' => 'required|string|max:2000'])['reply']);

        return back()->with('success', __('groups.done.question_answered'));
    }

    /** Stops the person who asked from sending more, answering events or joining. */
    public function block(Request $request, CommunityGroup $group, GroupQuestion $question): RedirectResponse
    {
        $this->authorizeLeader($request, $group);
        abort_unless($question->community_group_id === $group->id, 404);
        abort_if($group->membershipFor($question->user) !== null, 403);
        $group->block($question->user);
        ModerationLog::record('blocked', $group, $request->user(), $question->user_id);

        return back()->with('success', __('groups.done.sender_blocked', ['name' => $question->user->name]));
    }

    public function report(Request $request, CommunityGroup $group, GroupQuestion $question, Reports $reports): RedirectResponse
    {
        $this->authorizeLeader($request, $group);
        abort_unless($question->community_group_id === $group->id, 404);
        $reports->aboutQuestion($question, $request->user(), GroupSafetyController::reportData($request));

        return back()->with('success', __('groups.done.report_sent_hidden'));
    }

    private function authorizeLeader(Request $request, CommunityGroup $group): void
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupRules::for($group, $user)->editsSettings(), 403);
    }
}
