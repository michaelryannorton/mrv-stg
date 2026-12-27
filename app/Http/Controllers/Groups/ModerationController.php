<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\Appeals;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\Moderation;
use App\Support\Groups\Photos;
use App\Support\Groups\Polls;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\LimitHits;
use App\Support\Safety\SafetySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A group's Moderation page: posts that wait, pauses, and the rules for posting. */
class ModerationController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $this->moderator($request, $group);
        $runs = GroupRules::for($group, $user)->editsSettings();
        $members = $group->activeMemberships()->with('user:id,name')->get()
            ->sortBy(fn (GroupMembership $m) => mb_strtolower($m->user->name));
        $paused = $members->filter(fn (GroupMembership $m) => (bool) $m->posting_paused_until?->isFuture());

        return Inertia::render('groups/moderation', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'held' => $this->held($group),
            'siteHeld' => $this->siteHeld($group, $user),
            'repeated' => LimitHits::repeated($group)->map(fn (array $row) => ['id' => $row['id'], 'name' => $row['name'], 'hits' => $row['hits'], 'last' => Conversations::when($row['last'])])->all(),
            'flagDays' => (int) SafetySettings::get('flag.days', 7),
            'paused' => $paused->map(fn (GroupMembership $m) => [
                'id' => $m->id,
                'name' => $m->user->name,
                'until' => Conversations::when($m->posting_paused_until),
                'mayLift' => Moderation::mayPause($group, $user, $m),
            ])->values(),
            'pausable' => $members->filter(fn (GroupMembership $m) => ! $m->posting_paused_until?->isFuture() && Moderation::mayPause($group, $user, $m))
                ->map(fn (GroupMembership $m) => ['id' => $m->id, 'name' => $m->user->name])->values(),
            'days' => Moderation::PAUSE_DAYS,
            'mayChooseEveryone' => $this->choosesEveryone($group, $user),
            'rules' => $runs ? [
                'post_approval' => $group->post_approval,
                'event_topics' => $group->event_topics,
                'slow_mode_minutes' => $group->slow_mode_minutes,
                'held_words' => (string) $group->held_words,
                'topic_tags' => (string) $group->topic_tags,
                'require_topic_tag' => $group->require_topic_tag,
                'history_days' => $group->history_days === null ? 'all' : (string) $group->history_days,
                'anonymous_posting' => $group->anonymous_posting,
                'everyone_mention' => $group->everyone_mention,
            ] : null,
            'slowChoices' => Moderation::SLOW_MINUTES,
            'groupPause' => $runs ? ['joins' => $group->joins_paused_at !== null, 'posting' => $group->posting_paused_at !== null, 'messages' => $group->messages_paused_at !== null] : null,
            'appeals' => Appeals::waitingFor($user)->where('community_group_id', $group->id)->count(),
        ]);
    }

    public function updateRules(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $this->runner($request, $group);
        $data = $request->validate([
            'post_approval' => ['required', Rule::in(Moderation::APPROVAL)],
            'event_topics' => ['required', Rule::in(Moderation::EVENT_TOPICS)],
            'slow_mode_minutes' => ['required', 'integer', Rule::in(Moderation::SLOW_MINUTES)],
            'held_words' => 'nullable|string|max:2000',
            'topic_tags' => ['nullable', 'string', 'max:600', function (string $attribute, mixed $value, callable $fail) {
                $lines = array_filter(array_map('trim', preg_split('/\R/u', (string) $value) ?: []), fn (string $line) => $line !== '');
                if (count($lines) > Conversations::TAGS_MOST || collect($lines)->contains(fn (string $line) => mb_strlen($line) > Conversations::TAG_LENGTH)) {
                    $fail(__('groups.refused.tags', ['most' => Conversations::TAGS_MOST, 'length' => Conversations::TAG_LENGTH]));
                }
            }],
            'require_topic_tag' => 'boolean',
            'history_days' => ['sometimes', 'required', Rule::in(['all', ...array_map('strval', Moderation::HISTORY_DAYS)])],
            'anonymous_posting' => 'boolean',
            'everyone_mention' => ['sometimes', 'required', Rule::in(Moderation::EVERYONE)],
        ]);
        if (array_key_exists('history_days', $data)) {
            $data['history_days'] = $data['history_days'] === 'all' ? null : (int) $data['history_days'];
        }
        if (array_key_exists('everyone_mention', $data) && $data['everyone_mention'] !== $group->everyone_mention && ! $this->choosesEveryone($group, $user)) {
            return back()->with('error', __('groups.refused.everyone_owner_only'));
        }
        $group->fill($data);
        if ($group->isDirty()) {
            $group->save();
            ModerationLog::record('posting_rules_changed', $group, $user);
        }

        return back()->with('success', __('groups.done.saved'));
    }

    public function pauseGroup(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $this->runner($request, $group);
        $data = $request->validate(['what' => 'required|in:joins,posting,messages', 'on' => 'required|boolean']);
        Moderation::pauseGroup($group, $user, $data['what'], (bool) $data['on']);

        return back();
    }

    public function pauseMember(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        abort_unless($membership->community_group_id === $group->id, 404);
        abort_unless(Moderation::mayPause($group, $user, $membership), 403);
        $days = (int) $request->validate(['days' => ['required', 'integer', Rule::in(Moderation::PAUSE_DAYS)]])['days'];
        Moderation::pause($group, $user, $membership, $days);

        return back()->with('success', __('groups.done.posting_paused', ['name' => $membership->user->name]));
    }

    public function resumeMember(Request $request, CommunityGroup $group, GroupMembership $membership): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        abort_unless($membership->community_group_id === $group->id, 404);
        abort_unless(Moderation::mayPause($group, $user, $membership), 403);
        Moderation::pause($group, $user, $membership, null);

        return back()->with('success', __('groups.done.posting_resumed', ['name' => $membership->user->name]));
    }

    /** Approve or refuse a topic that waits. */
    public function topic(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        $post = GroupTopic::where('community_group_id', $group->id)->where('uuid', $topic)
            ->whereNotNull('held_at')->whereNull('removed_at')->firstOrFail();

        return $this->settle($request, $group, $post, $user);
    }

    public function reply(Request $request, CommunityGroup $group, int $reply): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        $post = GroupReply::with('topic')->whereHas('topic', fn ($t) => $t->where('community_group_id', $group->id)->whereNull('removed_at'))
            ->whereNotNull('held_at')->whereNull('removed_at')->findOrFail($reply);

        return $this->settle($request, $group, $post, $user);
    }

    private function settle(Request $request, CommunityGroup $group, GroupTopic|GroupReply $post, User $user): RedirectResponse
    {
        $approve = (bool) $request->validate(['approve' => 'required|boolean'])['approve'];
        $approve ? Moderation::approve($group, $post, $user) : Moderation::refuse($group, $post, $user);

        return back()->with('success', __($approve ? 'groups.done.post_approved' : 'groups.done.post_refused'));
    }

    /** Approve or refuse a waiting photo. */
    public function photo(Request $request, CommunityGroup $group, string $photo): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        $photo = GroupPhoto::where('community_group_id', $group->id)->where('uuid', $photo)
            ->whereNotNull('held_at')->whereNull('removed_at')->firstOrFail();
        $approve = $request->validate(['approve' => 'required|boolean'])['approve'];
        $approve ? Moderation::approve($group, $photo, $user) : Moderation::refuse($group, $photo, $user);

        return back()->with('success', __($approve ? 'groups.done.post_approved' : 'groups.done.post_refused'));
    }

    /** The owner or a co-organizer decides what the site held for review from a person of their group. */
    public function siteHold(Request $request, CommunityGroup $group, ContentHold $hold): RedirectResponse
    {
        $user = $this->moderator($request, $group);
        abort_unless($this->readsSiteHolds($group, $user), 403);
        abort_unless($hold->community_group_id === $group->id && $hold->parent_hold_id === null && $hold->scope === 'platform' && $hold->status === ContentHold::PENDING, 404);
        $request->validate(['approve' => 'required|boolean'])['approve']
            ? ContentHolds::approve($hold, $user)
            : ContentHolds::reject($hold, $user);

        return back()->with('success', __('groups.done.site_hold_settled'));
    }

    private function readsSiteHolds(CommunityGroup $group, User $user): bool
    {
        return $user->hasRole('administrator') || in_array(GroupRules::for($group, $user)->role(), GroupMembership::LEADERS, true);
    }

    /**
     * What the site holds for review from people of this group, for its owner and co-organizers. The writer is not told, and
     * what is shown is the text and who wrote it.
     *
     * @return list<array<string, mixed>>
     */
    private function siteHeld(CommunityGroup $group, User $user): array
    {
        if (! $this->readsSiteHolds($group, $user)) {
            return [];
        }
        $labels = collect(SafetySettings::get('contact.rules'))->pluck('label', 'key')->put('language', 'An offensive word');

        return ContentHolds::queue()->where('community_group_id', $group->id)->where('status', ContentHold::PENDING)
            ->with('person:id,name')->orderBy('created_at')->orderBy('id')->limit(100)->get()
            ->map(fn (ContentHold $hold) => [
                'id' => $hold->id,
                'kind' => ContentHold::KINDS[$hold->kind] ?? $hold->kind,
                'author' => $hold->person?->name,
                'made' => Conversations::when($hold->created_at),
                'reason' => collect($hold->rules)->map(fn ($key) => $labels[$key] ?? $key)->implode(', '),
                'text' => $hold->snapshot,
            ])->all();
    }

    /** @return list<array<string, mixed>> what waits, oldest first */
    private function held(CommunityGroup $group): array
    {
        $topics = GroupTopic::with('author:id,name')->where('community_group_id', $group->id)
            ->whereNotNull('held_at')->whereNull('removed_at')->get();
        $replies = GroupReply::with(['author:id,name', 'topic'])
            ->whereHas('topic', fn ($t) => $t->where('community_group_id', $group->id)->whereNull('removed_at'))
            ->whereNotNull('held_at')->whereNull('removed_at')->get();

        $photos = GroupPhoto::with('author:id,name')->where('community_group_id', $group->id)
            ->whereNotNull('held_at')->whereNull('removed_at')->get();

        return $topics->toBase()->concat($replies)->concat($photos)->sortBy('held_at')->map(function (GroupTopic|GroupReply|GroupPhoto $post) use ($group) {
            if ($post instanceof GroupPhoto) {
                return [
                    'key' => 'p'.$post->id,
                    'kind' => 'photo',
                    'id' => $post->uuid,
                    'topic' => null,
                    'title' => (string) $post->caption,
                    'body' => null,
                    'picture' => $post->erased_at === null ? Photos::url($group, $post, 'small') : null,
                    'author' => $post->author?->name,
                    'made' => Conversations::when($post->created_at),
                    'reason' => __("groups.held.{$post->held_reason}"),
                ];
            }

            $topic = $post instanceof GroupReply ? $post->topic : $post;

            return [
                'key' => ($post instanceof GroupReply ? 'r' : 't').$post->id,
                'kind' => $post instanceof GroupReply ? 'reply' : 'topic',
                'id' => $post instanceof GroupReply ? $post->id : $topic->uuid,
                'topic' => $topic->uuid,
                'title' => $topic->title,
                'body' => $post instanceof GroupTopic ? Polls::asText($post) : $post->body,
                'picture' => null,
                'author' => $post->author?->name,
                'made' => Conversations::when($post->created_at),
                'reason' => __("groups.held.{$post->held_reason}"),
            ];
        })->values()->all();
    }

    private function moderator(Request $request, CommunityGroup $group): User
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(Conversations::moderates($group, $user), 403);

        return $user;
    }

    /** Who may write to everyone is the owner's decision, so a co-organizer cannot widen it for themselves. */
    private function choosesEveryone(CommunityGroup $group, User $user): bool
    {
        return $user->hasRole('administrator') || GroupRules::for($group, $user)->isOwner();
    }

    private function runner(Request $request, CommunityGroup $group): User
    {
        $user = $this->moderator($request, $group);
        abort_unless(GroupRules::for($group, $user)->editsSettings(), 403);

        return $user;
    }
}
