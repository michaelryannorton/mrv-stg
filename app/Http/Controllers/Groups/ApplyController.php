<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Content\MarkdownTree;
use App\Support\Groups\Applications;
use App\Support\Groups\GroupPictures;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A person with an account asking to join a group that takes requests, and changing or taking back a request that is
 * waiting. A refusal never says which of the possible reasons it was. What the group's questions hold and what a
 * request says go only to the person who sent it and to those who decide.
 */
class ApplyController extends Controller implements HasMiddleware
{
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
        $waiting = Applications::pending($group, $user);
        if ($waiting === null && ! Applications::maysApply($group, $user)) {
            return redirect()->route('groups.show', $group->slug)->with('error', __('groups.refused.cannot_join_now'));
        }
        $declined = $waiting === null ? Applications::lastDeclined($group, $user) : null;

        return Inertia::render('groups/apply', [
            'slug' => $group->slug,
            'needsTerms' => ! Invitations::hasAcceptedTerms($user),
            'group' => [
                'name' => $group->name,
                'city' => $group->city,
                'picture' => GroupPictures::sources($group),
                'rules' => MarkdownTree::make((string) $group->rules),
                'hasRules' => Applications::hasRules($group),
            ],
            'questions' => Applications::questions($group),
            'application' => $waiting === null ? null : [
                'sentAt' => $waiting->created_at->toIso8601String(),
                'answers' => (object) Applications::answersById($waiting),
                'note' => $waiting->note,
                'rulesAgreed' => $waiting->rules_agreed_at !== null,
            ],
            'declined' => $declined === null ? null : ['at' => ($declined->decided_at ?? $declined->updated_at)->toIso8601String(), 'message' => $declined->decline_message],
        ]);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        if ($group->visibleTo($user)) {
            return redirect()->route('groups.show', $group->slug);
        }
        abort_unless($group->status === 'active' && in_array($group->visibility, ['public', 'listed'], true), 404);
        $data = $this->validated($request, $group);
        if (Applications::submit($group, $user, $data['answers'] ?? [], $data['note'] ?? null, (bool) ($data['rules_agreed'] ?? false)) !== Applications::ASKED) {
            return redirect()->route('groups.show', $group->slug)->with('error', __('groups.refused.cannot_join_now'));
        }
        Invitations::recordTerms($user);

        return redirect()->route('groups.apply.show', $group->slug)->with('success', __('groups.done.application_sent', ['group' => $group->name]));
    }

    public function update(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $waiting = Applications::pending($group, $user);
        abort_if($waiting === null, 404);
        $data = $this->validated($request, $group);
        Applications::revise($waiting, $user, $data['answers'] ?? [], $data['note'] ?? null, (bool) ($data['rules_agreed'] ?? false));

        return redirect()->route('groups.apply.show', $group->slug)->with('success', __('groups.done.application_changed'));
    }

    public function destroy(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        $waiting = Applications::pending($group, $user);
        abort_if($waiting === null, 404);
        Applications::withdraw($waiting, $user);

        return redirect()->route('groups.show', $group->slug)->with('success', __('groups.done.application_withdrawn', ['group' => $group->name]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, CommunityGroup $group): array
    {
        $rules = [
            'answers' => 'nullable|array',
            'answers.*' => 'nullable|string|max:2000',
            'note' => 'nullable|string|max:'.Applications::NOTE_LENGTH,
        ];
        $messages = [];
        if (Applications::hasRules($group)) {
            $rules['rules_agreed'] = 'accepted';
            $messages['rules_agreed.accepted'] = __('groups.refused.rules_to_agree');
        }
        if (! Invitations::hasAcceptedTerms($request->user())) {
            $rules['adult'] = 'accepted';
            $rules['terms'] = 'accepted';
            $messages['adult.accepted'] = __('groups.refused.adult_to_join');
            $messages['terms.accepted'] = __('groups.refused.terms_to_join');
        }

        return $request->validate($rules, $messages);
    }
}
