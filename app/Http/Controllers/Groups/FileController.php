<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupFile;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Documents shared with a group's members. */
class FileController extends Controller
{
    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);

        return Inertia::render('groups/files', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'files' => GroupFile::with('uploader:id,name')->where('community_group_id', $group->id)->latest('id')->get()
                ->map(fn (GroupFile $file) => [
                    'uuid' => $file->uuid,
                    'name' => $file->name,
                    'size' => Number::fileSize($file->bytes, precision: 1),
                    'by' => $file->uploader?->name,
                    'made' => Conversations::when($file->created_at),
                    'canRemove' => GroupFiles::mayRemove($group, $user, $file),
                ]),
            'canAdd' => $this->mayAdd($group, $user),
            'types' => GroupFiles::TYPES,
            'maxBytes' => GroupFiles::maxBytes(),
        ]);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);
        abort_unless($this->mayAdd($group, $user), 403);
        $request->validate(['file' => GroupFiles::rules()], [
            'file.extensions' => __('groups.refused.file_type'),
            'file.mimes' => __('groups.refused.file_type'),
        ]);
        if (GroupFile::where('community_group_id', $group->id)->count() >= GroupFiles::MOST) {
            return back()->with('error', __('groups.refused.files_full'));
        }
        GroupFiles::add($group, $user, $request->file('file'));

        return back()->with('success', __('groups.done.file_added'));
    }

    /** Always a download, never shown inside the site. */
    public function download(Request $request, CommunityGroup $group, string $file): StreamedResponse
    {
        abort_unless(Conversations::maySee($group, null, $request->user()), 404);
        $file = $this->find($group, $file);
        abort_unless(Storage::disk('local')->exists(GroupFiles::path($file)), 404);

        return Storage::disk('local')->download(GroupFiles::path($file), $file->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, CommunityGroup $group, string $file): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);
        $file = $this->find($group, $file);
        abort_unless(GroupFiles::mayRemove($group, $user, $file), 403);
        GroupFiles::remove($group, $file, $user);

        return back()->with('success', __('groups.done.file_removed'));
    }

    /** The owner, co-organizers and moderators, in an active group. */
    private function mayAdd(CommunityGroup $group, $user): bool
    {
        return Conversations::mayPost($group, null, $user) && Conversations::moderates($group, $user);
    }

    private function find(CommunityGroup $group, string $uuid): GroupFile
    {
        return GroupFile::where('community_group_id', $group->id)->where('uuid', $uuid)->firstOrFail();
    }
}
