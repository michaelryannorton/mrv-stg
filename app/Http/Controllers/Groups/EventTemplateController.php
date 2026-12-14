<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\ModerationLog;
use App\Support\Groups\EventTemplates;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Saving an event as a template, and removing one. */
class EventTemplateController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid): RedirectResponse
    {
        $this->authorizeScheduler($request, $group);
        $event = $group->events()->with('settings')->where('events.uuid', $uuid)->firstOrFail();
        $data = $request->validate(['name' => 'required|string|max:100']);

        if (EventTemplates::save($group, $event, $request->user(), trim($data['name'])) === null) {
            return back()->with('error', __('groups.refused.too_many_templates'));
        }
        ModerationLog::record('template_saved', $group, $request->user(), null, trim($data['name']));

        return back()->with('success', __('groups.done.template_saved'));
    }

    public function destroy(Request $request, CommunityGroup $group, int $template): RedirectResponse
    {
        $this->authorizeScheduler($request, $group);
        $row = EventTemplates::of($group)->findOrFail($template);
        $row->delete();
        ModerationLog::record('template_removed', $group, $request->user(), null, $row->name);

        return redirect()->route('groups.events.create', $group->slug)->with('success', __('groups.done.template_removed'));
    }

    private function authorizeScheduler(Request $request, CommunityGroup $group): void
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        abort_unless(GroupRules::for($group, $user)->schedulesEvents(), 403);
    }
}
