<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Support\Account\ProfilePictures;
use App\Support\Account\Suspension;
use App\Support\Groups\Conversations;
use App\Support\Groups\EventPictures;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\Photos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The report queue. Administrators see every report. */
class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $all = $request->boolean('all');

        return Inertia::render('admin/reports/index', [
            'all' => $all,
            'reports' => Report::with('group:id,name')
                ->when(! $all, fn ($q) => $q->whereIn('status', Report::WAITING))
                ->orderByDesc('urgent')->latest('id')->limit(200)->get()
                ->map(fn (Report $r) => [
                    'id' => $r->id,
                    'about' => $r->about(),
                    'group' => $r->group?->name,
                    'category' => Report::categoryLabel($r->category),
                    'urgent' => $r->urgent,
                    'status' => Report::statusLabel($r->status),
                    'made' => $r->created_at->copy()->setTimezone(GroupEvents::ZONE)->toFormattedDateString(),
                ]),
        ]);
    }

    public function show(Report $report): Response
    {
        $report->load(['group', 'reporter:id,name,email', 'subject:id,name,email', 'history.actor:id,name', 'history.target:id,name']);
        $membership = $this->membership($report);

        return Inertia::render('admin/reports/show', [
            'report' => [
                'id' => $report->id,
                'about' => $report->about(),
                'category' => Report::categoryLabel($report->category),
                'description' => $report->description,
                'urgent' => $report->urgent,
                'status' => $report->status,
                'made' => $report->created_at->setTimezone('America/Los_Angeles')->format('M j, Y g:i A').' Pacific',
                'wantsContact' => $report->wants_contact,
                'reporter' => $report->reporter?->only(['name', 'email']),
                // Sent from the open form by someone who was not signed in.
                'visitor' => $report->reporter_id === null ? ['email' => $report->reporter_email] : null,
                'subject' => $report->subject?->only(['name', 'email']),
                'group' => $report->group ? ['name' => $report->group->name, 'slug' => $report->group->slug, 'status' => $report->group->status] : null,
                'snapshot' => collect($report->snapshot)->map(fn ($value, $key) => [
                    'label' => ucfirst(str_replace('_', ' ', $key)),
                    'value' => is_array($value) ? collect($value)->map(fn ($link) => ($link['label'] ?? '').' '.($link['url'] ?? ''))->implode(', ') : (string) $value,
                ])->filter(fn (array $row) => $row['value'] !== '')->values(),
            ],
            'eventUrl' => $report->event !== null && $report->group !== null
                ? route('groups.events.show', [$report->group->slug, $report->event->uuid])
                : null,
            'canRemovePicture' => $report->event?->settings?->picture_key !== null,
            'canRemove' => $membership !== null,
            'canSuspend' => $this->suspendable($report) !== null,
            'canRemoveMessage' => $report->message !== null && $report->message->removed_at === null,
            'canRemovePost' => $this->reportedPost($report) !== null,
            'picture' => $report->photo === null || $report->photo->erased_at !== null || $report->group === null ? null : Photos::url($report->group, $report->photo, 'large'),
            'topicUrl' => $report->topic !== null && $report->topic->removed_at === null && $report->group !== null
                ? route('groups.topics.show', [$report->group->slug, $report->topic->uuid])
                : null,
            'canClearProfile' => $report->subject?->profile !== null
                && ($report->subject->profile->picture_key !== null || $report->subject->profile->bio !== null),
            'canArchive' => $report->group !== null && $report->group->status !== 'archived',
            'statuses' => Report::statusLabels(),
            'history' => $report->history->sortBy('id')->map(fn (ModerationLog $entry) => [
                'id' => $entry->id,
                'what' => ModerationLog::LABELS[$entry->action] ?? $entry->action,
                'note' => $entry->note,
                'who' => $entry->actor?->name,
                'when' => $entry->created_at->setTimezone('America/Los_Angeles')->format('M j g:i A'),
            ])->values(),
        ]);
    }

    /** Changes the status, adds a note, and takes an action on the person or the group. */
    public function update(Request $request, Report $report): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Report::STATUSES)],
            'note' => 'nullable|string|max:1000',
            'action' => ['nullable', Rule::in(['remove', 'ban', 'archive', 'clear_profile', 'remove_message', 'remove_picture', 'remove_post', 'suspend'])],
        ]);
        $action = $data['action'] ?? null;
        $admin = $request->user();

        if ($action === 'archive') {
            abort_unless($report->group !== null, 422);
            $report->group->update(['status' => 'archived']);
            ModerationLog::record('group_archived', $report->group, $admin, null, null, $report->id);
        } elseif ($action === 'remove_message') {
            abort_unless($report->message !== null && $report->message->removed_at === null, 422);
            GroupMessages::remove($report->message);
            ModerationLog::record('message_removed', $report->group, $admin, $report->subject_user_id, $report->message->subject, $report->id);
        } elseif ($action === 'remove_post') {
            $post = $this->reportedPost($report);
            abort_unless($post !== null, 422);
            match (true) {
                $post instanceof GroupPhoto => Photos::remove($report->group, $post, $admin, $report->id),
                $post instanceof GroupReply => Conversations::removeReply($report->group, $post, $admin, $report->id),
                default => Conversations::removeTopic($report->group, $post, $admin, $report->id),
            };
        } elseif ($action === 'remove_picture') {
            abort_unless($report->event?->settings?->picture_key !== null, 422);
            // The same picture may be on the later dates of a repeating event.
            app(EventPictures::class)->remove($report->event, laterDates: true);
            ModerationLog::record('picture_removed', $report->group, $admin, $report->subject_user_id, $report->event->title, $report->id);
        } elseif ($action === 'clear_profile') {
            $profile = $report->subject?->profile;
            abort_unless($profile !== null, 422);
            app(ProfilePictures::class)->remove($profile);
            $profile->update(['bio' => null]);
            // What they said about themselves in the group the report is from goes too.
            $report->group?->memberships()->where('user_id', $report->subject_user_id)->update(['nickname' => null, 'introduction' => null, 'member_tag' => null]);
            ModerationLog::record('profile_cleared', $report->group, $admin, $report->subject_user_id, null, $report->id);
        } elseif ($action === 'suspend') {
            $person = $this->suspendable($report);
            abort_unless($person !== null, 422);
            // The note is the reason, kept with the account.
            Suspension::suspend($person, $admin, isset($data['note']) ? Str::limit($data['note'], 197) : null, $report->id);
        } elseif ($action !== null) {
            $membership = $this->membership($report);
            abort_unless($membership !== null, 422);
            $status = $action === 'ban' ? 'banned' : 'removed';
            $report->group->end($membership, $status);
            ModerationLog::record($status, $report->group, $admin, $membership->user_id, null, $report->id);
        }

        $report->moveTo($action ? 'actioned' : $data['status'], $admin, $data['note'] ?? null);

        return back()->with('success', 'Report updated.');
    }

    /** The reported reply or topic, while it is still shown. */
    private function reportedPost(Report $report): GroupTopic|GroupReply|GroupPhoto|null
    {
        $post = match ($report->subject_type) {
            'reply' => $report->reply,
            'topic' => $report->topic,
            'photo' => $report->photo,
            default => null,
        };

        return $post !== null && $post->removed_at === null && $report->group !== null ? $post : null;
    }

    /** The person the report is about, while their account can be suspended and is not already. */
    private function suspendable(Report $report): ?User
    {
        $person = $report->subject_user_id ? User::find($report->subject_user_id) : null;

        return $person !== null && ! $person->isSuspended() && Suspension::allows($person) ? $person : null;
    }

    /** The reported person's place in the reported group, while they still hold one. */
    private function membership(Report $report): ?GroupMembership
    {
        return $report->group && $report->subject_user_id
            ? $report->group->activeMemberships()->where('user_id', $report->subject_user_id)->first()
            : null;
    }
}
