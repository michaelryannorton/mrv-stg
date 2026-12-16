<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireGroupTerms;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Groups\Appeals;
use App\Support\Groups\GroupCard;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\MyEvents;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicGroupEvent;
use App\Support\Groups\TopicReads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The directory of groups, open to anyone. A signed-in person also gets their own groups above it, and an
 * administrator the ones the directory leaves out. `?view=public` shows it as a person outside sees it.
 */
class GroupsHomeController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);

        $preview = $user !== null && $request->query('view') === 'public';
        $viewer = $preview ? null : $user;

        $roles = $viewer
            ? GroupMembership::where('user_id', $viewer->id)->where('status', 'active')->pluck('role', 'community_group_id')
            : collect();
        $isAdmin = (bool) $viewer?->hasRole('administrator');

        // A member's own groups are members' business, so the current terms come first.
        if ($roles->isNotEmpty() && ($away = RequireGroupTerms::turnAway($request))) {
            return $away;
        }

        $load = fn ($query) => $query->with('categories')->withCount('activeMemberships')->orderBy('name')->get();

        $mine = $roles->isEmpty() ? collect() : $load(CommunityGroup::whereIn('id', $roles->keys()))
            // A draft is shown to its leaders and to administrators only.
            ->filter(fn (CommunityGroup $g) => $isAdmin || $g->status !== 'draft' || in_array($roles->get($g->id), GroupMembership::LEADERS, true));

        $words = mb_substr(trim((string) $request->query('q')), 0, 100);
        $topic = mb_substr(trim((string) $request->query('topic')), 0, 100);
        $directory = PublicGroup::search(PublicGroup::listed()->whereNotIn('id', $roles->keys()), $words, $topic)->with('categories')->orderBy('name')->get();

        $others = $isAdmin
            ? $load(CommunityGroup::whereNotIn('id', $roles->keys()->merge($directory->pluck('id'))))
            : collect();

        return Inertia::render('groups/index', [
            'groups' => $mine->map(fn (CommunityGroup $g) => [...GroupCard::for($g, $roles->get($g->id)), 'unread' => TopicReads::count($g, $viewer)])->values(),
            'directory' => $directory->map(PublicGroup::card(...))->values(),
            'others' => $others->map(fn (CommunityGroup $g) => GroupCard::for($g))->values(),
            'appeals' => $viewer ? Appeals::waitingFor($viewer)->count() : 0,
            'member' => $viewer !== null,
            // Coming events in the person's own groups that they answered or are hosting.
            'next' => $viewer ? MyEvents::next($viewer) : [],
            // Coming events a person answered in groups they are not in, so that they can find them again.
            'answered' => $viewer ? self::answered($viewer, $roles->keys()->all()) : [],
            'preview' => $preview,
            'search' => ['q' => $words, 'topic' => $topic],
            'topics' => PublicGroup::topics(),
        ]);
    }

    /** @param  list<int>  $mine  the person's own groups */
    private static function answered(User $user, array $mine): array
    {
        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('group')
            ->whereNotNull('community_group_id')->whereNotIn('community_group_id', $mine)
            ->where('events.group_audience', 'public')
            ->upcoming()
            ->whereIn('id', EventResponse::where('user_id', $user->id)->where('answer', '!=', 'declined')->select('event_id'))
            ->orderBy('start_at')->limit(20)->get()
            ->filter(fn (Event $event) => PublicGroupEvent::find($event->group, $event->uuid) !== null)
            ->map(fn (Event $event) => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'when' => GroupEvents::when($event),
                'group' => $event->group->name,
                'slug' => $event->group->slug,
            ])->values()->all();
    }
}
