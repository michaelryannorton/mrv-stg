<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupAppeal;
use App\Models\GroupPhoto;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use App\Support\Safety\ContentHolds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A group's photos. They show people, so the files are on the private disk and are sent only after the same check as
 * the pages that list them. Each is drawn again on the way in, which leaves out where and when it was taken.
 */
class Photos
{
    /** The shared hosting account counts files, two to a photo. */
    public const MOST = 500;

    public const SIZES = ['small', 'large'];

    public const MAX_KILOBYTES = 15360;

    /** Each picture shown is a PHP request on a host that limits processes, so a page shows few. */
    public const PER_PAGE = 12;

    public function __construct(private MediaStore $media) {}

    /**
     * Stores the picture and returns it, held where the group's rules make it wait.
     *
     * @throws ContentException when the file is not a picture that can be redrawn
     */
    /** The largest picture this server takes, which can be less than the site allows. */
    public static function maxBytes(): int
    {
        return (int) min(self::MAX_KILOBYTES * 1024, UploadedFile::getMaxFilesize());
    }

    public function add(CommunityGroup $group, ?Event $event, User $author, UploadedFile $file, ?string $caption, bool $public = false): GroupPhoto
    {
        ['width' => $width, 'height' => $height, 'files' => $files] = $this->media->redraw($file->getRealPath());

        // The site's own check is silent and comes first; the group's rules are applied when a reviewer puts the photo up.
        $siteRules = ContentHolds::screen($author, (string) $caption, 'photo');
        $reason = $siteRules === null ? Conversations::holdReason($group, $author, (string) $caption) : null;
        $key = Str::lower(Str::random(24));
        Storage::disk('local')->put(self::path($group->id, $key, 'small'), $files[min(array_keys($files))]);
        Storage::disk('local')->put(self::path($group->id, $key, 'large'), $files[max(array_keys($files))]);

        $photo = GroupPhoto::create([
            'uuid' => (string) Str::uuid(),
            'community_group_id' => $group->id,
            'event_id' => $event?->id,
            'author_id' => $author->id,
            'key' => $key,
            'width' => $width,
            'height' => $height,
            'caption' => $caption,
            'held_at' => $reason === null ? null : now(),
            'held_reason' => $reason,
            'public_consent_at' => $public ? now() : null,
        ]);
        if ($siteRules !== null) {
            ContentHolds::screenRow('photo', $photo, $author, $group->id, (string) $caption);
        }

        return $photo;
    }

    public static function path(int $groupId, string $key, string $size): string
    {
        return "groups/{$groupId}/photos/{$key}-{$size}.webp";
    }

    public static function url(CommunityGroup $group, GroupPhoto $photo, string $size): string
    {
        return route('groups.photos.image', [$group->slug, $photo->uuid, $size], false);
    }

    /**
     * May this person be sent this photo? Its author and the moderators also see one that waits or was removed, so that
     * it can be approved, reported on or appealed.
     */
    public static function maySee(CommunityGroup $group, GroupPhoto $photo, User $viewer): bool
    {
        if ($photo->erased_at !== null) {
            return false;
        }
        $event = $photo->event_id === null ? null : $group->events()->with('settings')->find($photo->event_id);
        if ($photo->event_id !== null && $event === null) {
            return false;
        }
        // What the person reported is not shown to them again.
        if (! Conversations::maySee($group, $event, $viewer) || ReportedItems::has($viewer, 'photo', $photo->id)) {
            return false;
        }
        if ($photo->author_id === $viewer->id || Conversations::moderates($group, $viewer)) {
            return true;
        }

        return $photo->removed_at === null && $photo->held_at === null && ! in_array($photo->author_id, Blocks::hiddenFrom($viewer), true);
    }

    /**
     * The photos a person is shown, newest first: of one event, or the whole album with the events they may see. The
     * caller has asked Conversations::maySee() for the group, or for the event.
     *
     * @return Builder<GroupPhoto>
     */
    public static function listFor(CommunityGroup $group, ?Event $event, User $viewer): Builder
    {
        $hidden = Blocks::hiddenFrom($viewer);
        $moderates = Conversations::moderates($group, $viewer);
        $query = GroupPhoto::query()->with('author:id,name')
            ->where('community_group_id', $group->id)
            ->whereNull('removed_at')
            ->whereNotIn('id', ReportedItems::of($viewer, 'photo'))
            ->when(! $moderates, fn ($q) => $q->where(fn ($any) => $any->whereNull('held_at')->orWhere('author_id', $viewer->id)))
            ->where(fn ($any) => $any->whereNull('author_id')->orWhereNotIn('author_id', $hidden))
            ->latest('id');

        if ($event !== null) {
            return $query->where('event_id', $event->id);
        }
        $seen = self::eventsWithPhotos($group)->filter(fn (Event $one) => Conversations::maySee($group, $one, $viewer))->pluck('id');

        return $query->where(fn ($any) => $any->whereNull('event_id')->orWhereIn('event_id', $seen));
    }

    /** @return Collection<int, Event> */
    public static function eventsWithPhotos(CommunityGroup $group): Collection
    {
        return $group->events()->with('settings')
            ->whereIn('events.id', GroupPhoto::where('community_group_id', $group->id)->whereNull('removed_at')->whereNotNull('event_id')->select('event_id'))
            ->get();
    }

    /** One photo as a page shows it. The event's name is given where the page covers more than one. */
    public static function card(CommunityGroup $group, GroupPhoto $photo, User $viewer, ?Event $event = null): array
    {
        $open = $photo->held_at === null && $photo->removed_at === null;

        return [
            'uuid' => $photo->uuid,
            'small' => self::url($group, $photo, 'small'),
            'large' => self::url($group, $photo, 'large'),
            'width' => $photo->width,
            'height' => $photo->height,
            'caption' => $photo->caption,
            'author' => $photo->author?->name,
            'made' => Conversations::when($photo->created_at),
            'event' => $event === null ? null : ['uuid' => $event->uuid, 'title' => $event->title],
            'waiting' => $photo->held_at !== null,
            'canRemove' => Conversations::mayRemove($group, $viewer, $photo->author_id),
            'canReport' => $open && $photo->author_id !== $viewer->id,
            'onPublicPage' => $photo->public_at !== null,
            'publicNote' => $photo->public_note,
            'canShowPublicly' => $photo->public_at === null && GroupRules::for($group, $viewer)->editsSettings()
                && PublicPhotos::mayBeShown($group, $photo),
            // The person who added it can take their agreement back.
            'canTakeOff' => $photo->public_at !== null
                && ($photo->author_id === $viewer->id || GroupRules::for($group, $viewer)->editsSettings()),
        ];
    }

    /**
     * Takes a photo down. One a person removes themselves is gone, files and all; one a moderator removes is kept, for
     * an appeal and for the record.
     */
    public static function remove(CommunityGroup $group, GroupPhoto $photo, User $actor, ?int $reportId = null): void
    {
        if ($reportId === null && $photo->author_id === $actor->id && ! self::reported($photo)) {
            self::erase($photo);
            $photo->delete();

            return;
        }
        $photo->update(['removed_at' => now()]);
        if ($reportId !== null || $photo->author_id !== $actor->id) {
            ModerationLog::record('photo_removed', $group, $actor, $photo->author_id, $photo->caption, $reportId, photoId: $photo->id);
        }
    }

    /** Before an account is deleted: its photos go, except where a report holds one. */
    public static function forget(int $userId): void
    {
        // Including one the site holds for review, which only its author is shown.
        foreach (GroupPhoto::withoutGlobalScopes()->where('author_id', $userId)->get() as $photo) {
            if (self::reported($photo)) {
                $photo->update(['removed_at' => $photo->removed_at ?? now(), 'caption' => null]);

                continue;
            }
            self::erase($photo);
            $photo->delete();
        }
    }

    /**
     * Whether something about this removed photo is still being looked at: a report not yet settled, or an appeal not yet
     * decided.
     */
    public static function underReview(GroupPhoto $photo): bool
    {
        return Report::where('group_photo_id', $photo->id)->whereIn('status', Report::WAITING)->exists()
            || GroupAppeal::where('status', 'open')
                ->whereIn('moderation_log_id', ModerationLog::where('group_photo_id', $photo->id)->select('id'))->exists();
    }

    /**
     * An administrator deletes the files of a photo that was removed. The row, the report and the moderation log stay;
     * the caption goes, since it described a picture that is no longer kept.
     */
    public static function purge(GroupPhoto $photo, User $actor): void
    {
        self::erase($photo);
        $photo->update(['erased_at' => now(), 'caption' => null]);
        ModerationLog::record('photo_erased', $photo->group, $actor, $photo->author_id, null, null, photoId: $photo->id);
    }

    private static function reported(GroupPhoto $photo): bool
    {
        return Report::where('group_photo_id', $photo->id)->exists();
    }

    private static function erase(GroupPhoto $photo): void
    {
        Storage::disk('local')->delete(array_map(fn (string $size) => self::path($photo->community_group_id, $photo->key, $size), self::SIZES));
    }
}
