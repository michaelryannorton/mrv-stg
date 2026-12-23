<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupAppeal;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Support\Groups\Appeals;
use App\Support\Groups\Conversations;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\Photos;
use App\Support\Groups\Polls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A person's view of decisions about them, and the appeals leaders and administrators settle. */
class AppealController extends Controller
{
    /** Open also to a person who was removed or banned: it is where they appeal. Who decided is not named. */
    public function decisions(Request $request): Response
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        $decisions = Appeals::decisionsAbout($user);
        $groups = CommunityGroup::whereIn('id', $decisions->pluck('community_group_id'))->pluck('name', 'id');
        $appeals = GroupAppeal::whereIn('moderation_log_id', $decisions->pluck('id'))->get()->keyBy('moderation_log_id');

        return Inertia::render('groups/decisions', [
            'decisions' => $decisions->map(fn (ModerationLog $decision) => [
                'id' => $decision->id,
                'what' => __("groups.decision.{$decision->action}"),
                'group' => $groups[$decision->community_group_id] ?? '',
                'when' => Conversations::when($decision->created_at),
                ...$this->text($decision),
                'status' => ($appeal = $appeals->get($decision->id)) ? __("groups.appeal_status.{$appeal->status}") : null,
                'note' => $appeal?->note,
                'canAppeal' => Appeals::mayAppeal($decision, $user),
            ])->values(),
        ]);
    }

    public function store(Request $request, int $decision): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        $decision = ModerationLog::where('target_user_id', $user->id)->findOrFail($decision);
        abort_unless(Appeals::mayAppeal($decision, $user), 403);
        $body = $request->validate(['body' => 'required|string|max:2000'])['body'];
        Appeals::file($decision, $user, $body);

        return back()->with('success', __('groups.done.appeal_sent'));
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);

        return Inertia::render('groups/appeals', [
            'appeals' => Appeals::waitingFor($user)->map(fn (GroupAppeal $appeal) => [
                'id' => $appeal->id,
                'name' => $appeal->user->name,
                'group' => $appeal->group->name,
                'what' => __("groups.decision_about.{$appeal->decision->action}"),
                'decided' => Conversations::when($appeal->decision->created_at),
                ...$this->text($appeal->decision),
                'body' => $appeal->body,
                'made' => Conversations::when($appeal->created_at),
            ])->values(),
        ]);
    }

    public function update(Request $request, int $appeal): RedirectResponse
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);
        $appeal = GroupAppeal::with(['group', 'decision', 'user'])->findOrFail($appeal);
        abort_unless(Appeals::mayDecide($appeal, $user), 404);
        abort_unless($appeal->status === 'open', 403);
        $data = $request->validate(['outcome' => ['required', Rule::in(['upheld', 'overturned'])], 'note' => 'nullable|string|max:1000']);
        Appeals::decide($appeal, $user, $data['outcome'] === 'overturned', $data['note'] ?? null);

        return back()->with('success', __('groups.done.appeal_decided'));
    }

    /** @return array{title: string|null, text: string|null, picture: string|null} the post a decision was about, or a pause's length */
    private function text(ModerationLog $decision): array
    {
        // A pause has no post: its length, as recorded with the decision, is what there is to show.
        if ($decision->action === 'posting_paused' && $decision->note !== null) {
            return ['title' => null, 'text' => __('groups.paused_for', ['length' => $decision->note]), 'picture' => null];
        }
        $post = Appeals::post($decision);
        if ($post instanceof GroupPhoto) {
            return ['title' => null, 'text' => $post->caption, 'picture' => $post->erased_at === null ? Photos::url($post->group, $post, 'small') : null];
        }

        return [
            'picture' => null,
            'title' => $post instanceof GroupReply ? $post->topic->title : $post?->title,
            'text' => $post instanceof GroupTopic ? Polls::asText($post) : $post?->body,
        ];
    }
}
