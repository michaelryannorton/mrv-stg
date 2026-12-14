<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\User;
use App\Models\UserProfile;
use App\Support\Groups\CalendarFile;
use App\Support\Groups\Calendars;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventInvites;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as Page;

/** Calendar files for one event, and the private links a calendar app subscribes to. */
class CalendarController extends Controller
{
    public function index(Request $request): Page
    {
        $user = $this->member($request);
        $profile = UserProfile::where('user_id', $user->id)->first();
        $on = (bool) $profile?->calendar_on;

        return Inertia::render('groups/calendar', [
            'on' => $on,
            'mine' => $on ? Calendars::link($profile) : null,
            'groups' => $on
                ? array_map(fn (CommunityGroup $group) => ['name' => $group->name, 'url' => Calendars::link($profile, $group)], Calendars::groupsFor($user))
                : [],
        ]);
    }

    /** Turns the links on, or replaces them with new ones. */
    public function store(Request $request): RedirectResponse
    {
        $profile = UserProfile::firstOrCreate(['user_id' => $this->member($request)->id]);
        $renewed = (bool) $profile->calendar_on;
        $profile->forceFill(['calendar_on' => true, 'calendar_version' => (int) $profile->calendar_version + 1])->save();

        return back()->with('success', __($renewed ? 'groups.done.calendar_renewed' : 'groups.done.calendar_on'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        UserProfile::where('user_id', $this->member($request)->id)->update(['calendar_on' => false]);

        return back()->with('success', __('groups.done.calendar_off'));
    }

    /** One date, as a file to add to a calendar. */
    public function event(Request $request, CommunityGroup $group, string $uuid): Response
    {
        $user = $this->member($request);
        abort_unless($group->visibleTo($user), 404);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(EventInvites::sees($group, $event, $request->user()), 404);
        $rules = GroupRules::for($group, $user);
        abort_if($event->status === 'draft' && ! $rules->managesEvent($event) && EventHosts::invitation($event, $user) === null, 404);

        $name = (Str::slug(Str::limit($event->title, 60, '')) ?: 'event').'.ics';

        return $this->file(CalendarFile::make($group->name, [Calendars::entry($group, $event, $user)]), "attachment; filename=\"{$name}\"");
    }

    /** What a calendar app fetches: no sign-in, a signature instead. */
    public function feed(Request $request, int $user): Response
    {
        $profile = UserProfile::where('user_id', $user)->first();
        abort_unless($profile?->calendar_on && $profile->calendar_version === $request->integer('v'), 404);
        $person = User::findOrFail($user);
        abort_unless(MemberAccess::maySeeGroups($person) && ! $person->isSuspended(), 404);

        $slug = $request->string('group')->toString();
        $only = null;
        if ($slug !== '') {
            $only = collect(Calendars::groupsFor($person))->firstWhere('slug', $slug);
            abort_if($only === null, 404);
        }

        $response = $this->file(Calendars::feed($person, $only), 'inline; filename="calendar.ics"');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function member(Request $request): User
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user), 404);

        return $user;
    }

    private function file(string $contents, string $disposition): Response
    {
        return response($contents, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
