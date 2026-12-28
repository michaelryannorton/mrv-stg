<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireGroupTerms;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Support\Content\MarkdownTree;
use App\Support\Emails\EmailSwitches;
use App\Support\ExternalUrl;
use App\Support\Groups\Applications;
use App\Support\Groups\Blocks;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupCard;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\GroupPictures;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PinnedEvents;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicHosts;
use App\Support\Groups\Questions;
use App\Support\Groups\SharePicture;
use App\Support\Groups\StructuredData;
use App\Support\Safety\ContentHolds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A group's own page. */
class GroupController extends Controller
{
    /**
     * A member gets the group's screen; anyone else gets what the group's visibility allows. The group is looked
     * up here, not by the route, so that a signed-out visitor cannot tell a hidden group from no group.
     */
    public function show(Request $request, string $group): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);

        $group = CommunityGroup::where('slug', $group)->firstOrFail();
        $member = $user !== null && $group->visibleTo($user);
        $preview = $member && $request->query('view') === 'public';

        if (! $member || $preview) {
            // Not found, not forbidden: a person outside a hidden group is not told that it exists.
            abort_unless($preview || PublicGroup::isListed($group), 404);

            return $this->publicPage($group, $preview);
        }

        if ($away = RequireGroupTerms::turnAway($request)) {
            return $away;
        }

        $memberships = $group->activeMemberships()->with('user:id,name', 'user.profile')->get();
        $mine = $memberships->firstWhere('user_id', $user->id);
        $manage = GroupRules::for($group, $user);
        $hidden = Blocks::hiddenFrom($user);
        $order = array_flip(GroupMembership::ROLES);

        return Inertia::render('groups/show', [
            'group' => [
                'name' => $group->name,
                'slug' => $group->slug,
                'summary' => $group->summary,
                'description' => MarkdownTree::make((string) $group->description),
                'welcome' => $mine ? MarkdownTree::make((string) $group->welcome_message) : [],
                'rules' => MarkdownTree::make((string) $group->rules),
                'city' => $group->city,
                'status' => $group->status,
                'categories' => $group->categories->pluck('name')->sort()->values(),
                'links' => collect($group->links)
                    ->map(fn (array $link) => ['label' => $link['label'], 'url' => ExternalUrl::web($link['url'])])
                    ->filter(fn (array $link) => $link['url'] !== null)
                    ->values(),
                'picture' => GroupPictures::sources($group),
            ],
            'publicUrl' => route('groups.show', [$group->slug, 'view' => 'public']),
            // Asked of leaders and hosts: whether public pages may name them.
            'questionsWaiting' => $manage->editsSettings() ? Questions::waiting($group, $user) : null,
            'naming' => $mine && PublicHosts::mayBeNamed($group, $user) ? ['answer' => $mine->named_publicly] : null,
            'visibility' => $group->visibility,
            'role' => $mine ? GroupMembership::roleLabel($mine->role) : null,
            'memberCount' => $memberships->count(),
            // Names, roles and what each person put in their profile; never an email address. Null when the group does not show its list to this person.
            'members' => $group->showsMembersTo($user)
                ? $memberships
                    ->reject(fn (GroupMembership $m) => in_array($m->user_id, $hidden, true))
                    ->sortBy(fn (GroupMembership $m) => [$order[$m->role] ?? 9, mb_strtolower($m->user->name)])
                    ->map(fn (GroupMembership $m) => [
                        'id' => $m->id,
                        'name' => $m->user->name,
                        'picture' => $m->user->profile?->pictureUrl(),
                        'bio' => $m->user_id === $user->id ? (ContentHolds::pendingText('bio', $m->user_id) ?? $m->user->profile?->bio) : $m->user->profile?->bio,
                        'city' => $m->user->profile?->city,
                        'role' => $m->role === 'member' ? null : GroupMembership::roleLabel($m->role),
                        'title' => $m->title,
                        'nickname' => $m->nickname,
                        'introduction' => $m->user_id === $user->id ? (ContentHolds::pendingText('intro', $m->id) ?? $m->introduction) : $m->introduction,
                        'tag' => $m->member_tag,
                        'you' => $m->user_id === $user->id,
                    ])
                    ->values()
                : null,
            'editUrl' => $user->hasRole('administrator') ? route('admin.groups.edit', $group->id) : null,
            'inviteUrl' => config('groups.enabled') && $group->maySendInvitations($user) ? route('groups.invitations.index', $group->slug) : null,
            'manage' => [
                // How many requests to join wait, for those who decide on them; null where the group takes none and none wait.
                'joinRequests' => $manage->decidesJoins() && ($group->admission === 'approval' || Applications::waiting($group) > 0) ? Applications::waiting($group) : null,
                'members' => $manage->managesMembers(),
                'settings' => $manage->editsSettings(),
                'reports' => $manage->handlesReports(),
                'moderation' => $manage->handlesReports(),
                'held' => $manage->handlesReports()
                    ? GroupTopic::where('community_group_id', $group->id)->whereNotNull('held_at')->whereNull('removed_at')->count()
                        + GroupReply::whereNotNull('held_at')->whereNull('removed_at')
                            ->whereHas('topic', fn ($t) => $t->where('community_group_id', $group->id)->whereNull('removed_at'))->count()
                        + GroupPhoto::where('community_group_id', $group->id)->whereNotNull('held_at')->whereNull('removed_at')->count()
                    : 0,
                'openReports' => $manage->handlesReports()
                    ? Report::where('community_group_id', $group->id)->where('admin_only', false)->whereIn('status', Report::WAITING)->count()
                    : 0,
            ],
            'canLeave' => $mine !== null && $mine->role !== 'owner',
            // How a person who leaves gets back: on their own where the group is open, by asking where it takes requests.
            'leaveWay' => $group->takesOpenJoins() ? 'rejoin' : ($group->takesApplications() ? 'ask' : 'invite'),
            'emailLevel' => $mine?->event_email,
            'announcementEmail' => (bool) $mine?->announcement_email,
            'newEventEmail' => (bool) $mine?->new_event_email,
            'replyEmail' => (bool) $mine?->reply_email,
            // What the site is not emailing to anyone at present, said beside the choice it concerns.
            'emailsOff' => $mine === null ? [] : EmailSwitches::off(),
            // The owner's and co-organizers' own choice of mail about requests to join; others have none.
            'joinRequestMail' => $mine !== null && in_array($mine->role, GroupMembership::LEADERS, true) && $group->admission === 'approval' ? $mine->join_request_mail : null,
            'messages' => GroupMessages::view($group, null, $user),
            'scheduledMessages' => GroupMessages::waiting($group, $user),
            'cancelledMessages' => GroupMessages::cancelled($group, $user),
            'putOff' => ['from' => now(GroupEvents::ZONE)->addMinutes(GroupMessages::SCHEDULE_FROM_MINUTES)->format('Y-m-d\TH:i'), 'to' => now(GroupEvents::ZONE)->addDays(GroupMessages::SCHEDULE_TO_DAYS)->format('Y-m-d\TH:i')],
            'topics' => Conversations::cards($group, Conversations::topics($group, null, $user)->limit(5)->get(), $user),
            'pinnedEvents' => PinnedEvents::for($group, $user),
            'topicOptions' => Conversations::options($group, null, $user),
            'canStartTopic' => Conversations::mayStart($group, null, $user) && Conversations::pausedNote($group, $user) === null,
            'topicPausedNote' => Conversations::mayStart($group, null, $user) ? Conversations::pausedNote($group, $user) : null,
            'announceUrl' => $manage->sendsMessages() ? route('groups.messages.create', $group->slug) : null,
            'offeredToYou' => $mine !== null && $group->ownership_offered_to === $user->id,
            'reportCategories' => Report::categoryLabels(),
            'events' => GroupEvents::listFor($group, $user, $manage->schedulesEvents()),
            'scheduleUrl' => $manage->createsEvents() ? route('groups.events.create', $group->slug) : null,
        ]);
    }

    /**
     * What the public page offers about joining: null while membership is by invitation, otherwise one word (join, ask,
     * asked, or a sign-in prompt for either). A person
     * who cannot join (paused, removed, banned, suspended) is given the same word as a paused group, never a reason.
     */
    private function joining(CommunityGroup $group, bool $preview): ?string
    {
        $asking = $group->admission === 'approval' && in_array($group->visibility, ['public', 'listed'], true);
        if (! $asking && ($group->admission !== 'open' || $group->visibility !== 'public')) {
            return null;
        }
        $user = request()->user();
        if ($asking) {
            return match (true) {
                $preview => 'preview',
                $group->joins_paused_at !== null => 'closed',
                $user === null => 'ask-sign-in',
                Applications::pending($group, $user) !== null => 'asked',
                Applications::maysApply($group, $user) => 'ask',
                default => 'closed',
            };
        }

        return match (true) {
            $preview => 'preview',
            $group->joins_paused_at !== null => 'closed',
            $user === null => 'sign-in',
            Invitations::maysJoinOpen($group, $user) => 'join',
            default => 'closed',
        };
    }

    private function publicPage(CommunityGroup $group, bool $preview): Response
    {
        // A preview of a hidden group shows what choosing Public would show.
        $as = $group->visibility === 'listed' ? 'listed' : 'public';
        $page = PublicGroup::page($group, $as);

        return Inertia::render('groups/public', [
            'group' => $page,
            // For someone signed in who is not a member: asking the organizers.
            'contact' => ! $preview && ($asker = request()->user()) !== null && Questions::mayAsk($group, $asker)
                ? ['sent' => Questions::mine($group, $asker), 'needsTerms' => ! Invitations::hasAcceptedTerms($asker)]
                : null,
            // A calendar app cannot pass the invite-only gate, so no subscription is offered while it is on.
            'calendarUrl' => $as === 'public' && ! $preview && ! config('app.invite_only') && $group->visibility === 'public'
                ? route('groups.public-calendar', $group->slug)
                : null,
            'shareImage' => $as === 'public' ? SharePicture::of(GroupPictures::sources($group), '') : null,
            'preview' => $preview ? ['visibility' => $group->visibility, 'status' => $group->status] : null,
            'joining' => $this->joining($group, $preview),
            'structuredData' => $as === 'public' && ! $preview && $group->visibility === 'public'
                ? StructuredData::group($group, SharePicture::of(GroupPictures::sources($group), ''))
                : null,
            // For the tags a link preview reads.
            'title' => $group->name,
            'description' => GroupCard::summary($group),
        ]);
    }
}
