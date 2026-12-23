<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A person's calendar links and what goes in them. A link needs no sign-in, since a calendar app cannot: it carries a
 * signature, and gives what that person would be shown on the site now.
 */
class Calendars
{
    private const PAST_DAYS = 30;

    private const MOST = 500;

    /** An event with no end time is put in a calendar as this long. */
    private const MINUTES = 60;

    /** @return list<CommunityGroup> the groups whose events this person may have in a calendar */
    public static function groupsFor(User $user): array
    {
        return CommunityGroup::where('status', '!=', 'archived')
            ->whereHas('activeMemberships', fn (Builder $query) => $query->where('user_id', $user->id))
            ->orderBy('name')->get()
            ->filter(fn (CommunityGroup $group) => $group->visibleTo($user))->values()->all();
    }

    public static function link(UserProfile $profile, ?CommunityGroup $group = null): string
    {
        return url(URL::signedRoute('groups.calendar.feed', array_filter([
            'user' => $profile->user_id,
            'v' => $profile->calendar_version,
            'group' => $group?->slug,
        ]), absolute: false));
    }

    /** One group's events, or else those across all groups that the person has answered or is hosting. */
    public static function feed(User $user, ?CommunityGroup $only): string
    {
        $groups = collect(self::groupsFor($user))->when($only, fn (Collection $all) => $all->where('id', $only->id));
        $entries = [];
        foreach ($groups as $group) {
            $events = EventInvites::visible($group->events(), $group, $user)
                ->with(['settings', 'responses' => fn ($query) => $query->where('user_id', $user->id)])
                ->whereIn('events.status', ['scheduled', 'cancelled', 'postponed'])
                ->where('start_at', '>=', now()->subDays(self::PAST_DAYS))
                ->when($only === null, fn ($query) => $query->where(fn (Builder $mine) => $mine
                    ->whereHas('responses', fn (Builder $any) => $any->where('user_id', $user->id)->whereIn('answer', GroupNotices::TOLD_OF_CHANGES))
                    ->orWhereIn('events.id', self::hosting($user, 'event_id'))
                    ->orWhereIn('events.group_series_id', self::hosting($user, 'group_series_id'))))
                ->orderBy('start_at')->limit(self::MOST)->get();
            foreach ($events as $event) {
                $entries[] = self::entry($group, $event, $user);
            }
        }
        usort($entries, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return CalendarFile::make($only?->name ?? __('groups.calendar.mine'), array_slice($entries, 0, self::MOST));
    }

    /** @return array<string, mixed> */
    public static function entry(CommunityGroup $group, Event $event, User $user): array
    {
        $mine = $event->responses()->where('user_id', $user->id)->first(['answer', 'mode']);
        $answer = $mine?->answer;
        // Someone taking part online is sent the site's join address, not the room's address.
        $online = $answer === 'going' && $mine->mode === 'online' && EventAdmissions::hybrid($event);
        $told = GroupRules::for($group, $user)->knowsPlace($event, $answer);
        $page = route('groups.events.show', [$group->slug, $event->uuid]);
        $signup = $event->settings?->signup_url;
        $title = match (true) {
            $event->status === 'cancelled' => __('groups.calendar.cancelled', ['title' => $event->title]),
            $event->status === 'postponed' => __('groups.calendar.postponed', ['title' => $event->title]),
            $answer === 'waitlisted' => __('groups.calendar.waitlisted', ['title' => $event->title]),
            $answer === 'requested' => __('groups.calendar.requested', ['title' => $event->title]),
            $answer === 'interested' => __('groups.calendar.interested', ['title' => $event->title]),
            default => $event->title,
        };

        return [
            'uid' => $event->uuid.'@'.Str::slug((string) parse_url((string) config('app.url'), PHP_URL_HOST), '.'),
            'start' => $event->start_at,
            'end' => $event->end_at ?? $event->start_at->copy()->addMinutes(self::MINUTES),
            // The sign-up link is kept beside the event, so either may be the newer.
            'changed' => collect([$event->updated_at, $event->settings?->updated_at])->filter()->max() ?? now(),
            'summary' => $title,
            'location' => $online
                ? route('groups.events.join', [$group->slug, $event->uuid])
                : (implode(', ', array_filter([$event->location_name_override, $told ? $event->address_override : null])) ?: null),
            'description' => implode("\n\n", array_filter([
                $group->name,
                $event->description,
                // The site's join address, not the meeting's own: it asks who is opening it.
                $told && filled($event->join_url) && $event->status === 'scheduled'
                    ? __('groups.calendar.join', ['url' => route('groups.events.join', [$group->slug, $event->uuid])])
                    : null,
                $signup ? __('groups.calendar.signup', ['url' => $signup]) : null,
                __('groups.calendar.page', ['url' => $page]),
            ])),
            'url' => $online ? route('groups.events.join', [$group->slug, $event->uuid]) : $page,
            'status' => match (true) {
                // A postponed event is not happening at the time the calendar shows.
                in_array($event->status, ['cancelled', 'postponed'], true) => 'CANCELLED',
                in_array($answer, ['waitlisted', 'requested', 'interested'], true) => 'TENTATIVE',
                default => 'CONFIRMED',
            },
        ];
    }

    /** Ids of the events, or repeating events, this person has agreed to host. */
    public static function hosting(User $user, string $column): Builder
    {
        return EventHost::where('user_id', $user->id)->where('role', 'host')->where('status', 'accepted')->whereNotNull($column)->select($column);
    }
}
