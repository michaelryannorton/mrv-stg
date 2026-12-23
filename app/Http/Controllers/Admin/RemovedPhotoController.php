<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupPhoto;
use App\Models\ModerationLog;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Photos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Photos that were taken down and whose picture files are still kept, for administrators only. A photo a moderator
 * removes is kept for an appeal and for the record; nothing deletes it later, so an administrator does it here.
 */
class RemovedPhotoController extends Controller
{
    private const PER_PAGE = 40;

    /** Most that can be deleted in one request. */
    private const MOST_AT_ONCE = 100;

    public function index(Request $request): Response
    {
        $filters = $request->validate(['group' => 'nullable|integer', 'days' => 'nullable|integer|min:0|max:3650']);
        $photos = GroupPhoto::with(['group:id,name', 'author:id,name'])
            ->whereNotNull('removed_at')->whereNull('erased_at')
            ->when($filters['group'] ?? null, fn ($q, $group) => $q->where('community_group_id', $group))
            ->when(($filters['days'] ?? 0) > 0, fn ($q) => $q->where('removed_at', '<', now()->subDays((int) $filters['days'])))
            ->orderByDesc('removed_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        $removals = ModerationLog::with('actor:id,name')->where('action', 'photo_removed')
            ->whereIn('group_photo_id', $photos->pluck('id'))->latest('id')->get()->unique('group_photo_id')->keyBy('group_photo_id');

        return Inertia::render('admin/photos/index', [
            'photos' => $photos->map(fn (GroupPhoto $photo) => [
                'uuid' => $photo->uuid,
                'picture' => route('admin.photos.image', [$photo->uuid, 'small'], false),
                'group' => $photo->group?->name,
                'author' => $photo->author?->name,
                'caption' => $photo->caption,
                'removed' => $photo->removed_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                'removedBy' => $removals[$photo->id]?->actor?->name,
                'underReview' => Photos::underReview($photo),
            ])->values(),
            'groups' => CommunityGroup::orderBy('name')->get(['id', 'name']),
            'filters' => ['group' => $filters['group'] ?? null, 'days' => $filters['days'] ?? null],
            'total' => $photos->total(),
            'paging' => $this->paging($photos),
        ]);
    }

    /** The picture, to administrators, whatever the photo's state. */
    public function image(string $uuid, string $size): BinaryFileResponse
    {
        abort_unless(Str::isUuid($uuid) && in_array($size, Photos::SIZES, true), 404);
        $photo = GroupPhoto::where('uuid', $uuid)->whereNotNull('removed_at')->whereNull('erased_at')->firstOrFail();
        $path = Storage::disk('local')->path(Photos::path($photo->community_group_id, $photo->key, $size));
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Deletes the files of the photos chosen. One with a report or appeal still open is deleted only when the
     * administrator has said so, since the people deciding it may still need to see it.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'photos' => 'required|array|min:1|max:'.self::MOST_AT_ONCE,
            'photos.*' => 'uuid|distinct',
            'confirm_open' => 'nullable|boolean',
        ]);
        $photos = GroupPhoto::with('group')->whereIn('uuid', $data['photos'])->whereNotNull('removed_at')->whereNull('erased_at')->get();
        $open = $photos->filter(fn (GroupPhoto $photo) => Photos::underReview($photo));
        if ($open->isNotEmpty() && ! ($data['confirm_open'] ?? false)) {
            return back()->with('error', __('groups.refused.photos_under_review', ['count' => $open->count()]));
        }
        foreach ($photos as $photo) {
            Photos::purge($photo, $request->user());
        }

        return back()->with('success', trans_choice('groups.done.photos_erased', $photos->count(), ['count' => $photos->count()]));
    }

    /** @return array{prev: string|null, next: string|null, from: int, to: int} */
    private function paging(LengthAwarePaginator $photos): array
    {
        return ['prev' => $photos->previousPageUrl(), 'next' => $photos->nextPageUrl(), 'from' => (int) $photos->firstItem(), 'to' => (int) $photos->lastItem()];
    }
}
