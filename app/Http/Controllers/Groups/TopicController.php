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
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Polls;
use App\Support\Groups\Reactions;
use App\Support\Groups\TopicReads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Conversations in a group and about its events. */
class TopicController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);
        $tags = Conversations::tags($group);
        $tag = $request->query('tag');
        $tag = is_string($tag) && in_array($tag, $tags, true) ? $tag : null;
        $topics = Conversations::topics($group, null, $user, $tag)->paginate(20)->withQueryString();

        return Inertia::render('groups/topics/index', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'topics' => Conversations::cards($group, $topics->items(), $user),
            'tags' => $tags,
            'tag' => $tag,
            'options' => Conversations::options($group, null, $user),
            'scheduleUrl' => Conversations::moderates($group, $user) ? route('groups.topics.scheduled.index', $group->slug) : null,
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
        $data = $this->topicData($request, $event, $group);
        if ($refusal = Conversations::refusal($group, $user, 'topic', $data['title']."\n".$data['body'])) {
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

        TopicReads::mark($topic, $user);

        $replies = Conversations::visible($topic->replies()->with('author:id,name'), $group, $user, $hidden)->orderBy('id')->limit(500)->get();
        $reactions = Reactions::on('group_reply_id', $replies->pluck('id'), $user);

        return Inertia::render('groups/topics/show', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => $event === null ? null : ['uuid' => $event->uuid, 'title' => $event->title],
            'topic' => [
                'uuid' => $topic->uuid,
                'title' => $topic->title,
                'body' => $topic->body,
                'author' => Conversations::authorName($group, $topic, $user),
                'tag' => $topic->tag,
                'made' => Conversations::when($topic->created_at),
                'pinned' => $topic->pinned_at !== null,
                'closed' => $topic->closed_at !== null,
                'waiting' => $topic->held_at !== null,
                'canRemove' => Conversations::mayRemove($group, $user, $topic->author_id),
                'canReport' => $topic->author_id !== $user->id && $topic->body !== null && $topic->held_at === null,
                'reactions' => Reactions::on('group_topic_id', [$topic->id], $user)->get($topic->id, []),
            ],
            'poll' => Polls::forViewer($group, $topic, $user, $mayPost),
            // A person whose posting is paused does not react either.
            'canReact' => $topic->held_at === null && $mayPost && $paused === null,
            'replies' => $replies->map(fn (GroupReply $reply) => [
                'id' => $reply->id,
                'body' => $reply->body,
                'author' => Conversations::authorName($group, $reply, $user),
                'made' => Conversations::when($reply->created_at),
                'canRemove' => Conversations::mayRemove($group, $user, $reply->author_id),
                'canReport' => $reply->author_id !== $user->id && $reply->held_at === null,
                'waiting' => $reply->held_at !== null,
                'reactions' => $reactions->get($reply->id, []),
            ]),
            'options' => Conversations::options($group, $event, $user),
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
        $data = $request->validate(['body' => 'required|string|max:4000', 'anonymous' => 'sometimes|boolean']);
        if ($refusal = Conversations::refusal($group, $user, 'reply', $data['body'])) {
            return back()->with('error', $refusal);
        }
        $reply = Conversations::reply($topic, $user, $data['body'], (bool) ($data['anonymous'] ?? false));

        return $reply->held_at === null ? back() : back()->with('success', __('groups.done.post_waiting'));
    }

    /** Choose in the topic's poll; an empty list withdraws the vote. A pause on posting does not stop voting. */
    public function vote(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        abort_if($topic->poll_kind === null || in_array($topic->author_id, Blocks::hiddenFrom($user), true), 404);
        $this->authorizePost($group, $event, $user);
        abort_unless(Polls::open($topic), 403);
        $chosen = $request->validate([
            'options' => ['present', 'array', 'max:'.($topic->poll_multiple ? Polls::MAX : 1)],
            'options.*' => ['integer', 'distinct', Rule::exists('group_poll_options', 'id')->where('group_topic_id', $topic->id)],
        ])['options'];
        Polls::vote($topic, $user, array_map('intval', $chosen));

        return back()->with('success', __($chosen === [] ? 'groups.done.vote_withdrawn' : 'groups.done.voted'));
    }

    /** End the topic's poll, or open it again: its starter or a moderator. */
    public function poll(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        abort_if($topic->poll_kind === null, 404);
        $this->authorizePost($group, $event, $user);
        abort_unless($topic->held_at === null && Polls::mayEnd($group, $topic, $user), 403);
        Polls::end($group, $topic, $user, (bool) $request->validate(['ended' => 'required|boolean'])['ended']);

        return back();
    }

    public function react(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        abort_if(in_array($topic->author_id, Blocks::hiddenFrom($user), true), 404);

        return $this->setReaction($request, $group, $event, $topic, $user);
    }

    public function reactReply(Request $request, CommunityGroup $group, string $topic, int $reply): RedirectResponse
    {
        $user = $request->user();
        [$topic, $event] = $this->find($group, $topic, $user);
        $hidden = Blocks::hiddenFrom($user);
        abort_if(in_array($topic->author_id, $hidden, true), 404);
        $reply = $topic->replies()->whereNull('removed_at')->findOrFail($reply);
        abort_if(in_array($reply->author_id, $hidden, true) || ! Conversations::maySeePost($group, $user, $reply), 404);

        return $this->setReaction($request, $group, $event, $reply, $user);
    }

    private function setReaction(Request $request, CommunityGroup $group, ?Event $event, GroupTopic|GroupReply $post, User $user): RedirectResponse
    {
        $this->authorizePost($group, $event, $user);
        abort_if($post->held_at !== null || Conversations::pausedNote($group, $user) !== null, 403);
        $data = $request->validate(['kind' => ['required', Rule::in(Reactions::KINDS)], 'on' => 'required|boolean']);
        Reactions::set($post, $user, $data['kind'], (bool) $data['on']);

        return back();
    }

    /** Pin or close, or undo either. */
    public function update(Request $request, CommunityGroup $group, string $topic): RedirectResponse
    {
        $user = $request->user();
        [$topic] = $this->find($group, $topic, $user);
        abort_unless(Conversations::moderates($group, $user), 403);
        $data = $request->validate(['pinned' => 'sometimes|boolean', 'closed' => 'sometimes|boolean']);
        $message = null;
        foreach ($data as $what => $on) {
            Conversations::mark($group, $topic, $user, $what, (bool) $on);
            $message = match (true) {
                $what === 'pinned' && $on => __('groups.done.topic_pinned'),
                $what === 'pinned' => __('groups.done.topic_unpinned'),
                $on => __('groups.done.topic_closed'),
                default => __('groups.done.topic_reopened'),
            };
        }

        return $message === null ? back() : back()->with('success', $message);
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

    /**
     * A new topic's title, text and, where one was added, its poll. A poll may stand without text; a date poll belongs
     * to the group, not to an event that already has its date.
     *
     * @return array{title: string, body: string, poll?: array<string, mixed>}
     */
    private function topicData(Request $request, ?Event $event, CommunityGroup $group): array
    {
        $kind = $request->input('poll.kind');
        // Without a kind there is no poll, and nothing of one is kept.
        if (! is_string($kind) || $kind === '') {
            $kind = null;
        }
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'tag' => $event === null ? [Conversations::tags($group) !== [] && $group->require_topic_tag ? 'required' : 'nullable', 'string', Rule::in(Conversations::tags($group))] : 'prohibited',
            'anonymous' => 'sometimes|boolean',
            'body' => $kind === null ? 'required|string|max:4000' : 'nullable|string|max:4000',
            ...$kind === null ? [] : [
                'poll.kind' => ['required', Rule::in($event === null ? Polls::KINDS : ['choice'])],
                'poll.multiple' => 'sometimes|boolean',
                'poll.options' => ['required', 'array', 'list', 'min:'.Polls::MIN, 'max:'.Polls::MAX],
                ...$kind === 'date' ? [
                    'poll.options.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(GroupEvents::ZONE)->toDateString()],
                    'poll.options.*.time' => 'nullable|date_format:H:i',
                ] : [
                    'poll.options.*.label' => 'required|string|max:100|distinct:ignore_case',
                ],
            ],
        ], [
            'poll.options.*.label.distinct' => __('groups.refused.poll_same'),
            'poll.options.*.date.after_or_equal' => __('groups.refused.poll_past'),
        ]);
        $data['body'] ??= '';
        if ($kind === 'date') {
            $days = array_map(fn (array $option) => $option['date'].' '.($option['time'] ?? ''), $data['poll']['options']);
            if (count(array_unique($days)) !== count($days)) {
                throw ValidationException::withMessages(['poll.options' => __('groups.refused.poll_same')]);
            }
        }

        return $data;
    }

    /** What a list of topics needs to offer a new one, or to say why it does not. */
    private function postingProps(CommunityGroup $group, ?Event $event, User $user): array
    {
        $may = Conversations::mayStart($group, $event, $user);
        $paused = $may ? Conversations::pausedNote($group, $user) : null;

        return ['canPost' => $may && $paused === null, 'pausedNote' => $paused];
    }
}
