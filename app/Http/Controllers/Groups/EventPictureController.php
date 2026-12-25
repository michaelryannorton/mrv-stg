<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Rules\ImageDeclared;
use App\Support\Content\ContentException;
use App\Support\Groups\EventPictures;
use App\Support\Groups\GroupRules;
use App\Support\Groups\MemberAccess;
use App\Support\Pictures\ImageDeclaration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A leader or host putting a picture on an event, or taking it off. */
class EventPictureController extends Controller
{
    public function store(Request $request, CommunityGroup $group, string $uuid, EventPictures $pictures): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $data = $request->validate([
            'picture' => 'required|file|max:10240',
            'alt' => 'nullable|string|max:200',
            // The person uploading says that those pictured agreed.
            'agreed' => 'accepted',
            'later_dates' => 'boolean',
            'no_ai' => [new ImageDeclared],
        ], ['agreed.accepted' => __('groups.refused.picture_agreement')]);

        try {
            $pictures->replace($event, $request->file('picture')->getRealPath(), $data['alt'] ?? null, (bool) ($data['later_dates'] ?? false));
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }

        ImageDeclaration::record('event_picture', $event->id, $request->user());

        return back()->with('success', __('groups.done.picture_saved'));
    }

    public function destroy(Request $request, CommunityGroup $group, string $uuid, EventPictures $pictures): RedirectResponse
    {
        $event = $this->find($request, $group, $uuid);
        $pictures->remove($event, $request->boolean('later_dates'));

        return back()->with('success', __('groups.done.picture_removed'));
    }

    private function find(Request $request, CommunityGroup $group, string $uuid): Event
    {
        $user = $request->user();
        abort_unless(MemberAccess::maySeeGroups($user) && $group->visibleTo($user), 404);
        $event = $group->events()->where('events.uuid', $uuid)->firstOrFail();
        abort_unless(GroupRules::for($group, $user)->managesEvent($event), 403);

        return $event;
    }
}
