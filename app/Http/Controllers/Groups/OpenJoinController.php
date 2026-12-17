<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Content\MarkdownTree;
use App\Support\Groups\GroupPictures;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A person with an account joining a Public group that lets people join on their own. The page shows the group's rules
 * first and joining is a second step. A refusal never says which of the possible reasons it was.
 */
class OpenJoinController extends Controller implements HasMiddleware
{
    public function __construct(private Invitations $invitations) {}

    public static function middleware(): array
    {
        return [function (Request $request, \Closure $next) {
            abort_unless($request->user() && MemberAccess::maySeeGroups($request->user()), 404);

            return $next($request);
        }];
    }

    public function show(Request $request, CommunityGroup $group): Response|RedirectResponse
    {
        $user = $request->user();
        if ($group->visibleTo($user)) {
            return redirect()->route('groups.show', $group->slug);
        }
        // Nothing here for a group the public page does not show: a hidden group is not told to exist.
        abort_unless($group->status === 'active' && in_array($group->visibility, ['public', 'listed'], true), 404);
        if (! Invitations::maysJoinOpen($group, $user)) {
            return redirect()->route('groups.show', $group->slug)->with('error', __('groups.refused.cannot_join_now'));
        }

        return Inertia::render('groups/join/open', [
            'slug' => $group->slug,
            'needsTerms' => ! Invitations::hasAcceptedTerms($user),
            'group' => [
                'name' => $group->name,
                'city' => $group->city,
                'picture' => GroupPictures::sources($group),
                'rules' => MarkdownTree::make((string) $group->rules),
            ],
        ]);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        if ($group->visibleTo($user)) {
            return redirect()->route('groups.show', $group->slug);
        }
        abort_unless($group->status === 'active' && in_array($group->visibility, ['public', 'listed'], true), 404);
        if (! Invitations::hasAcceptedTerms($user)) {
            $request->validate(['adult' => 'accepted', 'terms' => 'accepted'], [
                'adult.accepted' => __('groups.refused.adult_to_join'),
                'terms.accepted' => __('groups.refused.terms_to_join'),
            ]);
        }
        if ($this->invitations->joinOpen($group, $user) !== Invitations::JOINED) {
            return redirect()->route('groups.show', $group->slug)->with('error', __('groups.refused.cannot_join_now'));
        }
        Invitations::recordTerms($user);

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.joined', ['group' => $group->name]));
    }
}
