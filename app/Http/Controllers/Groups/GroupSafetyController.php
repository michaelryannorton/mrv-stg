<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\EventFeedback;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\GroupPhoto;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\Blocks;
use App\Support\Groups\Conversations;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\Photos;
use App\Support\Groups\ReportedItems;
use App\Support\Groups\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What a person can do for their own safety (report, block), and the reports a group's leaders handle. */
class GroupSafetyController extends Controller
{
    public function reportGroup(Request $request, CommunityGroup $group, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $reports->aboutGroup($group, $user, self::reportData($request));

        return back()->with('success', __('groups.done.report_sent'));
    }

    public function reportMember(Request $request, CommunityGroup $group, GroupMembership $membership, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $this->otherMember($membership, $group, $user);

        $data = self::reportData($request);
        $reports->aboutMember($membership, $user, $data);
        if ($request->boolean('block')) {
            Blocks::add($user, $membership->user_id);
        }

        return back()->with('success', __('groups.done.report_sent'));
    }

    public function reportMessage(Request $request, CommunityGroup $group, GroupMessage $message, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $event = $message->event_id === null ? null : $group->events()->findOrFail($message->event_id);
        // Only what this person can see can be reported, and not their own.
        abort_unless($message->community_group_id === $group->id && $message->removed_at === null && GroupMessages::isReleased($message) && GroupMessages::mayRead($group, $event, $user), 404);
        abort_if($message->author_id === $user->id, 403);

        $reports->aboutMessage($message, $user, self::reportData($request));

        return back()->with('success', __('groups.done.report_sent_hidden'));
    }

    public function reportTopic(Request $request, CommunityGroup $group, string $topic, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $topic = $this->post($group, $topic, $user);
        abort_if($topic->author_id === $user->id, 403);

        $reports->aboutTopic($group, $topic, $user, self::reportData($request));

        // The conversation is no longer shown to this person, so they go to the list it was in.
        $event = $topic->event_id === null ? null : $group->events()->find($topic->event_id);

        return redirect($event === null ? route('groups.topics.index', $group->slug) : route('groups.events.show', [$group->slug, $event->uuid]))
            ->with('success', __('groups.done.report_sent_hidden'));
    }

    public function reportReply(Request $request, CommunityGroup $group, string $topic, int $reply, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $reply = Conversations::shown($this->post($group, $topic, $user)->replies(), Blocks::hiddenFrom($user), ReportedItems::of($user, 'reply'))->findOrFail($reply);
        abort_if($reply->author_id === $user->id, 403);

        $reports->aboutReply($group, $reply, $user, self::reportData($request));

        return back()->with('success', __('groups.done.report_sent_hidden'));
    }

    public function reportPhoto(Request $request, CommunityGroup $group, string $photo, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $photo = GroupPhoto::where('community_group_id', $group->id)->where('uuid', $photo)
            ->whereNull('removed_at')->whereNull('held_at')->firstOrFail();
        abort_unless(Photos::maySee($group, $photo, $user), 404);
        abort_if($photo->author_id === $user->id, 403);

        $reports->aboutPhoto($group, $photo, $user, self::reportData($request));

        return back()->with('success', __('groups.done.report_sent_hidden'));
    }

    /** Only those who run the event read feedback, so only they can report it. */
    public function reportFeedback(Request $request, CommunityGroup $group, string $uuid, string $feedback, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event), 403);
        $row = EventFeedback::with('user:id,name')->where('event_id', $event->id)->where('uuid', $feedback)->whereNull('removed_at')->firstOrFail();
        abort_if($row->user_id === $user->id, 403);

        $reports->aboutFeedback($group, $event, $row, $user, self::reportData($request));

        return back()->with('success', __('groups.done.report_sent_hidden'));
    }

    /** A topic this person can read now; only what can be seen can be reported. */
    private function post(CommunityGroup $group, string $uuid, User $user): GroupTopic
    {
        $topic = GroupTopic::where('community_group_id', $group->id)->where('uuid', $uuid)->whereNull('removed_at')->firstOrFail();
        $event = $topic->event_id === null ? null : $group->events()->with('settings')->findOrFail($topic->event_id);
        abort_unless(Conversations::maySee($group, $event, $user) && Conversations::maySeePost($group, $user, $topic)
            && ! in_array($topic->author_id, Blocks::hiddenFrom($user), true), 404);

        return $topic;
    }

    public function reportEvent(Request $request, CommunityGroup $group, string $uuid, Reports $reports): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $request->user()), 404);
        $rules = GroupRules::for($group, $user);
        abort_if($event->status === 'draft' && ! $rules->managesEvent($event) && EventHosts::invitation($event, $user) === null, 404);
        abort_if($event->created_by_user_id === $user->id, 403);

        $reports->aboutEvent($group, $event, $user, self::reportData($request));

        // The event is no longer shown to this person, except to those who lead the group, who stay on its page.
        if (GroupRules::for($group, $user)->editsSettings()) {
            return back()->with('success', __('groups.done.report_sent'));
        }

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.report_sent_hidden'));
    }

    public function block(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        $this->otherMember($membership, $group, $user);
        Blocks::add($user, $membership->user_id);

        return back()->with('success', __('groups.done.blocked', ['name' => $membership->user->name]));
    }

    public function blocked(Request $request): Response
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);

        return Inertia::render('groups/blocked', [
            'blocked' => DB::table('user_blocks')->join('users', 'users.id', '=', 'user_blocks.blocked_id')
                ->where('blocker_id', $request->user()->id)->orderBy('users.name')
                ->get(['user_blocks.id', 'users.name']),
            'hidden' => ReportedItems::hidden($request->user()),
        ]);
    }

    /** Only one's own hidden item comes back; anyone else's is left alone and reported as done. */
    public function showAgain(Request $request, int $report): RedirectResponse
    {
        abort_unless(MemberAccess::maySeeGroups($request->user()), 404);
        ReportedItems::showAgain($request->user(), $report);

        return back()->with('success', __('groups.done.shown_again'));
    }

    public function unblock(Request $request, int $block): RedirectResponse
    {
        // Only one's own block is removed; anyone else's is left alone and reported as done.
        DB::table('user_blocks')->where('id', $block)->where('blocker_id', $request->user()->id)->delete();

        return back()->with('success', __('groups.done.unblocked'));
    }

    /** The group's own reports, less those kept for administrators. Leaders are not told who reported. */
    public function reports(Request $request, CommunityGroup $group): Response
    {
        $user = $this->viewer($request, $group);
        abort_unless(GroupRules::for($group, $user)->handlesReports(), 403);

        return Inertia::render('groups/reports', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'statuses' => Report::statusLabels(),
            'reports' => Report::with(['topic:id,uuid,removed_at', 'photo'])->where('community_group_id', $group->id)->where('admin_only', false)->latest('id')->limit(100)->get()
                ->map(fn (Report $r) => [
                    'id' => $r->id,
                    'about' => $r->about(),
                    'category' => Report::categoryLabel($r->category),
                    'description' => $r->description,
                    'status' => $r->status,
                    'made' => $r->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                    // Where a reported post can be read, while it is still there.
                    'url' => $r->topic !== null && $r->topic->removed_at === null
                        ? route('groups.topics.show', [$group->slug, $r->topic->uuid])
                        : null,
                    'picture' => $r->photo === null || $r->photo->erased_at !== null ? null : Photos::url($group, $r->photo, 'small'),
                ]),
        ]);
    }

    public function updateReport(Request $request, CommunityGroup $group, Report $report): RedirectResponse
    {
        $user = $this->viewer($request, $group);
        abort_unless($report->community_group_id === $group->id && ! $report->admin_only, 404);
        // Nobody handles a report about themselves.
        abort_unless(GroupRules::for($group, $user)->handlesReports() && $report->subject_user_id !== $user->id, 403);

        $data = $request->validate(['status' => ['required', Rule::in(Report::STATUSES)], 'note' => 'nullable|string|max:1000']);
        $report->moveTo($data['status'], $user, $data['note'] ?? null);

        return back()->with('success', __('groups.done.report_updated'));
    }

    private function viewer(Request $request, CommunityGroup $group): User
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);

        return $user;
    }

    private function otherMember(GroupMembership $membership, CommunityGroup $group, User $user): void
    {
        abort_unless($membership->community_group_id === $group->id && $membership->status === 'active', 404);
        abort_if($membership->user_id === $user->id, 403);
    }

    /** What every report form sends. */
    public static function reportData(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(Report::CATEGORIES)],
            'description' => 'nullable|string|max:2000',
            'wants_contact' => 'boolean',
        ]);
    }
}
