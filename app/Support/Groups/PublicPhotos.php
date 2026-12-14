<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupPhoto;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The photos on a group's public page. One is there only when the person who added it agreed to that and a leader
 * picked it, and only while nothing is against it. No name and no caption goes with it: members are never named to
 * outsiders, so a leader writes the description a visitor reads.
 */
class PublicPhotos
{
    /** Each is a PHP request from every visitor, on a host that limits processes. */
    public const MOST = 6;

    /** @return Builder<GroupPhoto> what a visitor may be sent, newest pick first */
    public static function shown(CommunityGroup $group): Builder
    {
        return GroupPhoto::query()
            ->where('community_group_id', $group->id)
            ->whereNotNull('public_at')
            ->whereNotNull('public_consent_at')
            ->whereNull('removed_at')
            ->whereNull('held_at')
            ->whereNotIn('id', Report::whereIn('status', Report::WAITING)->whereNotNull('group_photo_id')->select('group_photo_id'))
            ->where(fn ($any) => $any->whereNull('event_id')->orWhereIn('event_id', self::publicEvents($group)))
            ->orderByDesc('public_at')->orderByDesc('id');
    }

    /** @return list<array{src: string, large: string, width: int, height: int, description: ?string}> */
    public static function of(CommunityGroup $group): array
    {
        return self::shown($group)->limit(self::MOST)->get()->map(fn (GroupPhoto $photo) => [
            'src' => self::url($group, $photo, 'small'),
            'large' => self::url($group, $photo, 'large'),
            'width' => $photo->width,
            'height' => $photo->height,
            'description' => $photo->public_note,
        ])->values()->all();
    }

    public static function url(CommunityGroup $group, GroupPhoto $photo, string $size): string
    {
        return route('groups.public-photo', [$group->slug, $photo->uuid, $size], false);
    }

    /** Could a leader put this one on the public page? */
    public static function mayBeShown(CommunityGroup $group, GroupPhoto $photo): bool
    {
        return $photo->public_consent_at !== null && $photo->removed_at === null && $photo->held_at === null
            && ! Report::whereIn('status', Report::WAITING)->where('group_photo_id', $photo->id)->exists()
            && ($photo->event_id === null || self::publicEvents($group)->where('events.id', $photo->event_id)->exists());
    }

    public static function isFull(CommunityGroup $group): bool
    {
        return GroupPhoto::where('community_group_id', $group->id)->whereNotNull('public_at')->count() >= self::MOST;
    }

    public static function show(GroupPhoto $photo, User $leader, ?string $description): void
    {
        $photo->update(['public_at' => $photo->public_at ?? now(), 'public_by' => $leader->id, 'public_note' => $description]);
    }

    public static function takeOff(GroupPhoto $photo): void
    {
        $photo->update(['public_at' => null, 'public_by' => null, 'public_note' => null]);
    }

    /** A photo of an event is as public as the event is. */
    private static function publicEvents(CommunityGroup $group): Builder
    {
        return Event::query()->published()->where('events.community_group_id', $group->id)->select('events.id');
    }
}
