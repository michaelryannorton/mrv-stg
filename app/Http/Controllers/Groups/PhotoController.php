<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupPhoto;
use App\Models\Report;
use App\Rules\ImageDeclared;
use App\Support\Content\ContentException;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Photos;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicPhotos;
use App\Support\Pictures\ImageDeclaration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** A group's photos: the album, adding one, sending the file, and taking it down. */
class PhotoController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);
        $photos = Photos::listFor($group, null, $user)->paginate(Photos::PER_PAGE);
        $events = Photos::eventsWithPhotos($group)->keyBy('id');
        $may = Conversations::mayPost($group, null, $user);
        $paused = $may ? Conversations::pausedNote($group, $user) : null;

        return Inertia::render('groups/photos', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'photos' => collect($photos->items())
                ->map(fn (GroupPhoto $photo) => Photos::card($group, $photo, $user, $events->get($photo->event_id))),
            'newer' => $photos->previousPageUrl(),
            'older' => $photos->nextPageUrl(),
            'canAdd' => $may && $paused === null,
            'maxBytes' => Photos::maxBytes(),
            'pausedNote' => $paused,
            'reportCategories' => Report::categoryLabels(),
        ]);
    }

    public function store(Request $request, CommunityGroup $group, Photos $photos): RedirectResponse
    {
        $user = $request->user();
        $uuid = $request->validate(['event' => 'nullable|uuid'])['event'] ?? null;
        $event = $uuid === null ? null : $group->events()->with('settings')->where('events.uuid', $uuid)->first();
        abort_if($uuid !== null && $event === null, 404);
        abort_unless(Conversations::maySee($group, $event, $user), 404);
        abort_unless(Conversations::mayPost($group, $event, $user), 403);
        $data = $request->validate([
            'picture' => 'required|file|max:'.Photos::MAX_KILOBYTES,
            'caption' => 'nullable|string|max:200',
            // That everyone who can be recognized agreed.
            'consent' => 'accepted',
            // That it may be shown to anyone, which is not required.
            'public' => 'nullable|boolean',
            'no_ai' => [new ImageDeclared],
        ]);
        if (GroupPhoto::where('community_group_id', $group->id)->whereNull('removed_at')->count() >= Photos::MOST) {
            return back()->with('error', __('groups.refused.album_full'));
        }
        if ($refusal = Conversations::refusal($group, $user, 'photo')) {
            return back()->with('error', $refusal);
        }
        try {
            $photo = $photos->add($group, $event, $user, $request->file('picture'), $data['caption'] ?? null, (bool) ($data['public'] ?? false));
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }

        ImageDeclaration::record('group_photo', $photo->id, $user);

        return back()->with('success', __($photo->held_at === null ? 'groups.done.photo_added' : 'groups.done.post_waiting'));
    }

    /** The file itself, to those who may see it. */
    public function image(Request $request, CommunityGroup $group, string $photo, string $size): BinaryFileResponse
    {
        $photo = $this->find($group, $photo);
        abort_unless(Photos::maySee($group, $photo, $request->user()), 404);
        $path = Storage::disk('local')->path(Photos::path($group->id, $photo->key, $size));
        abort_unless(is_file($path), 404);

        // Kept by this browser for an hour, so a photo that is taken down stops showing soon after.
        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A leader puts a photo on the group's public page. */
    public function showPublicly(Request $request, CommunityGroup $group, string $photo): RedirectResponse
    {
        $user = $request->user();
        $photo = $this->find($group, $photo);
        abort_unless(Photos::maySee($group, $photo, $user), 404);
        abort_unless(GroupRules::for($group, $user)->editsSettings() && PublicPhotos::mayBeShown($group, $photo), 403);
        $data = $request->validate(['description' => 'nullable|string|max:150']);
        if ($photo->public_at === null && PublicPhotos::isFull($group)) {
            return back()->with('error', __('groups.refused.public_photos_full'));
        }
        PublicPhotos::show($photo, $user, $data['description'] ?? null);

        return back()->with('success', __('groups.done.photo_public'));
    }

    public function takeOffPublicPage(Request $request, CommunityGroup $group, string $photo): RedirectResponse
    {
        $user = $request->user();
        $photo = $this->find($group, $photo);
        abort_unless(Photos::maySee($group, $photo, $user), 404);
        abort_unless($photo->author_id === $user->id || GroupRules::for($group, $user)->editsSettings(), 403);
        PublicPhotos::takeOff($photo);

        return back()->with('success', __('groups.done.photo_not_public'));
    }

    /**
     * A picked photo, to anyone. It answers only while the group is Public, except to those who edit the page, who see
     * it in the preview. The group is looked up here so that a hidden one cannot be told from none.
     */
    public function publicImage(Request $request, string $group, string $photo, string $size): BinaryFileResponse
    {
        $group = CommunityGroup::where('slug', $group)->firstOrFail();
        $editor = $request->user() !== null && GroupRules::for($group, $request->user())->editsSettings();
        abort_unless($editor || (PublicGroup::isListed($group) && $group->visibility === 'public'), 404);
        $photo = PublicPhotos::shown($group)->where('uuid', $photo)->firstOrFail();
        $path = Storage::disk('local')->path(Photos::path($group->id, $photo->key, $size));
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, CommunityGroup $group, string $photo): RedirectResponse
    {
        $user = $request->user();
        $photo = $this->find($group, $photo);
        abort_unless($photo->removed_at === null && Photos::maySee($group, $photo, $user), 404);
        abort_unless(Conversations::mayRemove($group, $user, $photo->author_id), 403);
        Photos::remove($group, $photo, $user);

        return back()->with('success', __('groups.done.photo_removed'));
    }

    private function find(CommunityGroup $group, string $uuid): GroupPhoto
    {
        return GroupPhoto::where('community_group_id', $group->id)->where('uuid', $uuid)->firstOrFail();
    }
}
