<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupTopicSchedule;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\TopicSchedules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Topics a group's moderators write ahead of time, for the site to post once or on a rhythm. */
class TopicScheduleController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $this->authorizeLeader($request, $group);

        return Inertia::render('groups/topics/scheduled', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'schedules' => TopicSchedules::list($group),
            'tags' => Conversations::tags($group),
            'requireTag' => $group->require_topic_tag,
            'most' => TopicSchedules::MOST,
            'from' => now(GroupEvents::ZONE)->addMinutes(TopicSchedules::FROM_MINUTES)->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $this->authorizeLeader($request, $group);
        abort_if($group->status === 'archived', 403);
        $tags = Conversations::tags($group);
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string|max:4000',
            'tag' => [$tags !== [] && $group->require_topic_tag ? 'required' : 'nullable', 'string', Rule::in($tags)],
            'frequency' => ['required', Rule::in(TopicSchedules::FREQUENCIES)],
            'first' => 'required|date_format:Y-m-d\TH:i',
            'ends_on' => 'nullable|date_format:Y-m-d|after:first',
        ]);
        if ($group->topicSchedules()->where('active', true)->count() >= TopicSchedules::MOST) {
            return back()->with('error', __('groups.refused.schedule_most', ['most' => TopicSchedules::MOST]));
        }
        TopicSchedules::create($group, $user, $data);
        ModerationLog::record('topic_scheduled', $group, $user, null, $data['title']);

        return back()->with('success', __('groups.done.topic_scheduled'));
    }

    public function destroy(Request $request, CommunityGroup $group, GroupTopicSchedule $schedule): RedirectResponse
    {
        $user = $this->authorizeLeader($request, $group);
        abort_unless($schedule->community_group_id === $group->id && $schedule->active, 404);
        $schedule->update(['active' => false]);
        ModerationLog::record('topic_schedule_removed', $group, $user, $schedule->author_id, $schedule->title);

        return back()->with('success', __('groups.done.topic_schedule_removed'));
    }

    private function authorizeLeader(Request $request, CommunityGroup $group): User
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(Conversations::moderates($group, $user), 403);

        return $user;
    }
}
