<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\Report;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicGroupEvent;
use App\Support\Groups\Reports;
use App\Support\SubmissionFormGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reporting a public group or event page without signing in, or from outside the group. The same two checks as the
 * public event form keep scripts out, and the route limits how many one address sends.
 */
class GroupConcernController extends Controller
{
    public function create(Request $request, CommunityGroup $group): Response
    {
        $event = $this->event($request, $group, $request->query('event'));

        return Inertia::render('groups/concern', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => $event === null ? null : ['uuid' => $event->uuid, 'title' => $event->title],
            'categories' => Report::categoryLabels(),
            'signedIn' => $request->user() !== null,
            'formToken' => SubmissionFormGuard::issue(),
        ]);
    }

    public function store(Request $request, CommunityGroup $group, Reports $reports): RedirectResponse
    {
        $event = $this->event($request, $group, $request->input('event'));
        $guard = SubmissionFormGuard::check($request->input('website'), $request->input('form_token'));
        // A script is told nothing: it sees what a person would.
        if ($guard === SubmissionFormGuard::BOT) {
            return back()->with('success', __('groups.done.concern_sent'));
        }
        if ($guard !== SubmissionFormGuard::OK) {
            throw ValidationException::withMessages(['form' => __($guard === SubmissionFormGuard::TOO_FAST
                ? 'groups.refused.concern_too_fast'
                : 'groups.refused.concern_reload')]);
        }
        $user = $request->user();
        $data = $request->validate([
            'category' => ['required', Rule::in(Report::CATEGORIES)],
            'description' => ['required', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $data['wants_contact'] = $user !== null ? $request->boolean('wants_contact') : ! empty($data['email']);
        $reports->fromPublicPage($group, $event, $user, $data);

        return back()->with('success', __('groups.done.concern_sent'));
    }

    /** Only what has a public page can be reported here. */
    private function event(Request $request, CommunityGroup $group, mixed $uuid): ?Event
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);
        if ($uuid === null || $uuid === '') {
            abort_unless(PublicGroup::isListed($group), 404);

            return null;
        }
        abort_unless(is_string($uuid), 404);
        $event = PublicGroupEvent::find($group, $uuid);
        abort_if($event === null, 404);

        return $event;
    }
}
