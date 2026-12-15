<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\Channel;
use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\Market;
use App\Models\Organization;
use App\Models\User;
use App\Support\Dashboard\Waiting;
use App\Support\Events\OrganizationListing;
use App\Support\Groups\Appeals;
use App\Support\Groups\Calendars;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use App\Support\Groups\LeaderWaiting;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\MyEvents;
use App\Support\Groups\TopicReads;
use App\Support\Markets\MarketAttention;
use App\Support\Markets\MarketSeasons;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** The first screen after signing in: what waits for this person, and then what is coming for them. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $groups = MemberAccess::maySeeGroups($user);
        // What is inside a group is shown only after the current terms are accepted, as on the group's own screens.
        $terms = $groups && ! $user->hasRole('administrator') && ! Invitations::hasAcceptedTerms($user)
            && GroupMembership::where('user_id', $user->id)->where('status', 'active')->exists();
        $inside = $groups && ! $terms;

        return Inertia::render('dashboard', [
            'queues' => Waiting::queues($user),
            'groupWork' => $inside ? LeaderWaiting::for($user) : [],
            'appeals' => $inside ? Appeals::waitingFor($user)->count() : 0,
            'next' => $inside ? MyEvents::next($user, elsewhere: true) : [],
            'conversations' => $inside ? $this->conversations($user) : [],
            'leads' => $inside ? $this->leads($user) : [],
            'termsNeeded' => $terms,
            'channels' => $user->can('channels.curate') ? $this->channels($user) : [],
            'artist' => $user->hasRole('artist') ? $this->artist($user) : null,
            'markets' => $user->hasRole('market_manager') ? $this->markets($user) : null,
            'organizations' => $user->hasRole('organization_manager') ? $this->organizations($user) : null,
        ]);
    }

    /** @return list<array{name: string, slug: string, count: int}> the person's groups with something new */
    private function conversations(User $user): array
    {
        return collect(Calendars::groupsFor($user))
            ->map(fn (CommunityGroup $group) => ['name' => $group->name, 'slug' => $group->slug, 'count' => TopicReads::count($group, $user)])
            ->filter(fn (array $row) => $row['count'] > 0)->values()->all();
    }

    /** @return list<array{name: string, slug: string}> the groups this person can schedule for as a leader */
    private function leads(User $user): array
    {
        return collect(Calendars::groupsFor($user))
            ->filter(fn (CommunityGroup $group) => in_array(GroupRules::for($group, $user)->role(), GroupMembership::LEADERS, true)
                && GroupRules::for($group, $user)->schedulesEvents())
            ->map(fn (CommunityGroup $group) => ['name' => $group->name, 'slug' => $group->slug])->values()->all();
    }

    /** @return list<array{name: string, slug: string, upcoming: int}> the channels this person is assigned to */
    private function channels(User $user): array
    {
        return $user->curatedChannels()->where('channels.status', '!=', 'archived')->orderBy('channels.name')->get()
            ->map(fn (Channel $channel) => [
                'name' => $channel->name,
                'slug' => $channel->slug,
                'upcoming' => $channel->events()->visibleToCurators()->upcoming()->count(),
            ])->values()->all();
    }

    /** @return list<array{id: int, name: string, upcoming: int, differs: int, waiting: int}> the organizations this manager looks after */
    private function organizations(User $user): array
    {
        return $user->managedOrganizations()->orderBy('organizations.name')->get()
            ->map(fn (Organization $organization) => ['id' => $organization->id, 'name' => $organization->name, ...OrganizationListing::counts($organization->id)])
            ->values()->all();
    }

    /** @return list<array{id: int, name: string, checked: string, attention: list<string>}> the markets this manager looks after */
    private function markets(User $user): array
    {
        $today = MarketSeasons::today();
        $stale = MarketAttention::staleBefore($today);

        return $user->managedMarkets()->orderBy('markets.name')->get()
            ->map(fn (Market $market) => Arr::only(MarketAttention::row($market, $today, $stale), ['id', 'name', 'checked', 'attention']))
            ->values()->all();
    }

    /** @return array{linked: bool, changes: bool, pictures: int, shows: int} what this artist sent that is still waiting */
    private function artist(User $user): array
    {
        $artist = Artist::where('user_id', $user->id)->first();

        return [
            'linked' => $artist !== null,
            'changes' => $artist?->changes()->where('status', 'pending')->exists() ?? false,
            'pictures' => ArtPicture::where('added_by', $user->id)->where('in_review', true)->count(),
            'shows' => $artist === null ? 0
                : ArtShow::awaiting()->whereHas('artists', fn ($q) => $q->where('artists.id', $artist->id))->count(),
        ];
    }
}
