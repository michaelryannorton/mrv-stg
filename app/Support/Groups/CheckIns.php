<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Recording who came. */
class CheckIns
{
    private const HOURS_BEFORE = 2;

    private const DAYS_AFTER = 7;

    public static function isOpen(Event $event): bool
    {
        return $event->status === 'scheduled'
            && now()->between($event->start_at->copy()->subHours(self::HOURS_BEFORE), $event->lastMoment()->copy()->addDays(self::DAYS_AFTER));
    }

    /**
     * The people who can be checked in: those who answered that they might come and those already recorded; for the
     * group's leaders, every other member too. A helper is given names only.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function people(CommunityGroup $group, Event $event, User $viewer): array
    {
        $rules = GroupRules::for($group, $viewer);
        $sees = $rules->managesEvent($event);
        $answers = $event->responses()->whereIn('answer', GroupNotices::COMING)->pluck('answer', 'user_id');
        $guests = $event->responses()->where('answer', 'going')->whereNotNull('guests')->pluck('guests', 'user_id');
        $present = EventCheckin::with('checkedBy:id,name')->where('event_id', $event->id)->get()->keyBy('user_id');
        $opened = $sees ? DB::table('event_joins')->where('event_id', $event->id)->pluck('user_id')->all() : [];

        // Whoever lets people in can ask for a waiver that is still missing.
        $signed = EventQuestions::acceptedBy($event);

        $ids = $answers->keys()->merge($present->keys());
        if ($rules->editsSettings()) {
            $ids = $ids->merge($group->activeMemberships()->pluck('user_id'));
        }
        $order = ['going' => 0, 'waitlisted' => 1, 'interested' => 2];

        return User::whereIn('id', $ids->unique())->get(['id', 'name'])
            ->sortBy(fn (User $user) => [$order[$answers[$user->id] ?? ''] ?? 3, mb_strtolower($user->name)])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'answer' => $sees ? ($answers[$user->id] ?? null) : null,
                'present' => $present->has($user->id),
                // A helper needs these to let people in; guests are not checked in one by one.
                'guests' => $guests[$user->id] ?? [],
                'recorded' => $sees && $present->has($user->id)
                    ? [
                        'by' => $present[$user->id]->checkedBy?->name,
                        'at' => $present[$user->id]->created_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('LT'),
                    ]
                    : null,
                'openedLink' => in_array($user->id, $opened, true),
                'noWaiver' => $signed !== null && ($answers[$user->id] ?? null) === 'going' && ! in_array($user->id, $signed, true),
            ])->values()->all();
    }

    /**
     * One person's own record, newest first. The event's page is linked only while they can still open it.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function history(User $user): array
    {
        $ids = EventCheckin::where('user_id', $user->id)->pluck('event_id');

        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('group')->whereIn('id', $ids)->orderByDesc('start_at')->limit(200)->get()
            ->map(fn (Event $event) => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'when' => GroupEvents::when($event),
                'group' => $event->group?->name,
                'slug' => $event->group?->membershipFor($user) !== null && $event->group->visibleTo($user) ? $event->group->slug : null,
            ])->all();
    }
}
