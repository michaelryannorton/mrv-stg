<?php

namespace App\Support\Groups;

use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupEventTemplate;
use App\Models\User;

/**
 * A group's saved kinds of event: everything about one but its date. They can hold an address or online link that
 * members are not all shown, so only the people who schedule for the group save, use and remove them.
 */
class EventTemplates
{
    public const MOST = 30;

    /** A name already in use is replaced. Null when the group has as many as it may. */
    public static function save(CommunityGroup $group, Event $event, User $actor, string $name): ?GroupEventTemplate
    {
        $existing = self::of($group)->where('name', $name)->first();
        if ($existing === null && self::of($group)->count() >= self::MOST) {
            return null;
        }
        $details = RepeatingEvents::details(GroupEvents::formValues($event));
        unset($details['draft']);

        $template = $existing ?? new GroupEventTemplate(['community_group_id' => $group->id, 'name' => $name]);
        $template->fill(['details' => $details, 'created_by' => $actor->id])->save();

        return $template;
    }

    /** @return list<array{id: int, name: string}> */
    public static function names(CommunityGroup $group): array
    {
        return self::of($group)->orderBy('name')->get()->map(fn (GroupEventTemplate $row) => ['id' => $row->id, 'name' => $row->name])->all();
    }

    /** @return array<string, mixed> what the new event form starts from */
    public static function values(CommunityGroup $group, int $id): array
    {
        $details = self::of($group)->findOrFail($id)->details;

        $values = array_map(fn (mixed $value) => $value ?? '', [
            ...$details,
            'access' => EventDetails::accessForm($details['access'] ?? null),
            // A topic removed from the site since is left out.
            'category_ids' => Category::query()->whereIn('id', $details['category_ids'] ?? [])->pluck('id')->all(),
        ]);

        return [...$values, 'venue_id' => $details['venue_id'] ?? null, 'questions' => $details['questions'] ?? []];
    }

    public static function of(CommunityGroup $group)
    {
        return GroupEventTemplate::query()->where('community_group_id', $group->id);
    }
}
