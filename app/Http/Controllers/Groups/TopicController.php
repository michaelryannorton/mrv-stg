<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\Blocks;
use App\Support\Groups\Conversations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** Conversations in a group and about its events. */
class TopicController extends Controller
{
    /** How many posts, topics and replies together, one person may write in how many seconds. */
    private const POSTS = [20, 600];

    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);
        $topics = Conversations::topics($group, null, $user)->paginate(20);

        return Inertia::render('groups/topics/index', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'topics' => collect($topics->items())->map(Conversations::card(...)),
            'newer' => $topics->previousPageUrl(),
            'older' => $topics->nextPageUrl(),
            ...$this->postingProps($group, null, $user),
        ]);
    }

    /** A new topic, in the group or, with the event's address, about one of its events. */
    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $uuid = $request->validate(['event' => 'nullable|uuid'])['event'] ?? null;
        $event = $uuid === null ? null : $group->events()->with('settings')->where('events.uuid', $uuid)->first();
        abort_if($uuid !== null && $event === null, 404);
        $this->authorizePost($group, $event, $user);
        abort_unless(Conversations::mayStart($group, $event, $user), 403);
        $data = $request->validate(['title' => 'required|string|max:150', 'body' => 'required|string|max:4000']);
        if ($refusal = $this->refusal($group, $user)) {
            return back()->with('error', $refusal);
        }
        $topic = Conversations::start($group, $event, $user, $data);

        return redirect()->route('groups.topics.show', [$group->slug, $topic->uuid])
            ->with('success', __($topic->held_at === null ? 'groups.done.topic_started' : 'groups.done.post_waiting'));
    }

    public function show(Request $request, CommunityGroup $group, string $topic): Response
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        $hidden = Blocks::hiddenFrom($user);
        // Nobody blocked either way is read, by either of the two.
        abort_if(in_array($topic->author_id, $hidden, true), 404);
        $open = $topic->closed_at === null && $topic->held_at === null;
        $mayPost = Conversations::mayPost($group, $event, $user);
        $paused = $mayPost ? Conversations::pausedNote($group, $user) : null;

        return Inertia::render('groups/topics/show', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => $event === null ? null : ['uuid' => $event->uuid, 'title' => $event->title],
            'topic' => [
                'uuid' => $topic->uuid,
                'title' => $topic->title,
                'body' => $topic->body,
                'author' => $topic->author?->name,
                'made' => Conversations::when($topic->created_at),
                'pinned' => $topic->pinned_at !== null,
                'closed' => $topic->closed_at !== null,
                'waiting' => $topic->held_at !== null,
                'canRemove' => Conversations::mayRemove($group, $user, $topic->author_id),
                'canReport' => $topic->author_id !== $user->id && $topic->body !== null && $topic->held_at === null,
            ],
            'replies' => Conversations::visible($topic->replies()->with('author:id,name'), $group, $user, $hidden)->orderBy('id')->limit(500)->get()
                ->map(fn (GroupReply $reply) => [
                    'id' => $reply->id,
                    'body' => $reply->body,
                    'author' => $reply->author?->name,
                    'made' => Conversations::when($reply->created_at),
                    'canRemove' => Conversations::mayRemove($group, $user, $reply->author_id),
                    'canReport' => $reply->author_id !== $user->id && $reply->held_at === null,
                    'waiting' => $reply->held_at !== null,
                ]),
            'canReply' => $open && $mayPost && $paused === null,
            'pausedNote' => $open ? $paused : null,
            'moderates' => Conversations::moderates($group, $user),
            'reportCategories' => Report::categoryLabels(),
        ]);
    }

    public function reply(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        abort_if(in_array($topic->author_id, Blocks::hiddenFrom($user), true), 404);
        $this->authorizePost($group, $event, $user);
        abort_if($topic->closed_at !== null || $topic->held_at !== null, 403);
        $data = $request->validate(['body' => 'required|string|max:4000']);
        if ($refusal = $this->refusal($group, $user)) {
            return back()->with('error', $refusal);
        }
        $reply = Conversations::reply($topic, $user, $data['body']);

        return $reply->held_at === null ? back() : back()->with('success', __('groups.done.post_waiting'));
    }

    /** Pin or close, or undo either. */
    public function update(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic] = $this->find($group, $topic, $user);
        abort_unless(Conversations::moderates($group, $user), 403);
        $data = $request->validate(['pinned' => 'sometimes|boolean', 'closed' => 'sometimes|boolean']);
        foreach ($data as $what => $on) {
            Conversations::mark($group, $topic, $user, $what, (bool) $on);
        }

        return back();
    }

    public function destroy(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        abort_unless(Conversations::mayRemove($group, $user, $topic->author_id), 403);
        Conversations::removeTopic($group, $topic, $user);
        $back = $event === null
            ? route('groups.topics.index', $group->slug)
            : route('groups.events.show', [$group->slug, $event->uuid]);

        return redirect($back)->with('success', __('groups.done.topic_removed'));
    }

    public function destroyReply(Request $request, CommunityGroup $group, string $topic, int $reply): RedirectResponse
    {
        $user = $request->user();
        [$topic] = $this->find($group, $topic, $user);
        $reply = $topic->replies()->whereNull('removed_at')->findOrFail($reply);
        abort_unless(Conversations::maySeePost($group, $user, $reply), 404);
        abort_unless(Conversations::mayRemove($group, $user, $reply->author_id), 403);
        Conversations::removeReply($group, $reply, $user);

        return back()->with('success', __('groups.done.reply_removed'));
    }

    /**
     * A topic of this group that this person may read, and the event it is about. Anything else is not found.
     *
     * @return array{0: GroupTopic, 1: Event|null}
     */
    private function find(CommunityGroup $group, string $uuid, User $user): array
    {
        $topic = GroupTopic::with('author:id,name')->where('community_group_id', $group->id)->where('uuid', $uuid)
            ->whereNull('removed_at')->firstOrFail();
        $event = $topic->event_id === null ? null : $group->events()->with('settings')->findOrFail($topic->event_id);
        abort_unless(Conversations::maySee($group, $event, $user) && Conversations::maySeePost($group, $user, $topic), 404);

        return [$topic, $event];
    }

    private function authorizePost(CommunityGroup $group, ?Event $event, User $user): void
    {
        abort_unless(Conversations::maySee($group, $event, $user), 404);
        abort_unless(Conversations::mayPost($group, $event, $user), 403);
    }

    /** What a list of topics needs to offer a new one, or to say why it does not. */
    private function postingProps(CommunityGroup $group, ?Event $event, User $user): array
    {
        $may = Conversations::mayStart($group, $event, $user);
        $paused = $may ? Conversations::pausedNote($group, $user) : null;

        return ['canPost' => $may && $paused === null, 'pausedNote' => $paused];
    }

    /** Null when this person may post now, and counts the post; or else what to tell them. */
    private function refusal(CommunityGroup $group, User $user): ?string
    {
        if ($paused = Conversations::pausedNote($group, $user)) {
            return $paused;
        }
        if ($minutes = Conversations::slowWait($group, $user)) {
            return __('groups.refused.slow_mode', ['minutes' => $minutes]);
        }
        $key = "group-post:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::POSTS[0])) {
            return __('groups.refused.posting_fast', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]);
        }
        RateLimiter::hit($key, self::POSTS[1]);

        return null;
    }
}
