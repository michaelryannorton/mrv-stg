<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What happened in a group in the last month, for one member: new conversations, events, announcements and people.
 * Each line is asked the same questions as the page it points to, so the feed shows nobody anything they could not
 * open, and an anonymous post is named as the topic page names it.
 */
class ActivityFeed
{
    public const DAYS = 30;

    public const MOST = 60;

    /** @return list<array{kind: string, text: string, url: string|null, when: string}> */
    public static function for(CommunityGroup $group, User $viewer): array
    {
        $since = now()->subDays(self::DAYS);
        $hidden = Blocks::hiddenFrom($viewer);
        $lines = new Collection;

        foreach (Conversations::topics($group, null, $viewer)->where('created_at', '>=', $since)->limit(40)->get() as $topic) {
            if ($topic->held_at !== null) {
                continue;
            }
            $lines->push([
                'at' => $topic->created_at,
                'kind' => 'topic',
                'who' => Conversations::authorName($group, $topic, $viewer),
                'text' => $topic->title,
                'url' => route('groups.topics.show', [$group->slug, $topic->uuid]),
            ]);
        }

        $events = $group->events()->with('settings')->where('events.status', 'scheduled')->where('events.created_at', '>=', $since)->latest('events.created_at')->limit(40)->get();
        foreach ($events as $event) {
            if ($event->lastMoment()->isFuture() && EventInvites::sees($group, $event, $viewer)) {
                $lines->push(['at' => $event->created_at, 'kind' => 'event', 'who' => null, 'text' => $event->title, 'url' => route('groups.events.show', [$group->slug, $event->uuid])]);
            }
        }

        $messages = GroupMessage::where('community_group_id', $group->id)->whereNull('event_id')->released()->whereNull('removed_at')
            ->whereNotIn('id', ReportedItems::of($viewer, 'message'))->whereNotIn('author_id', $hidden)
            ->where(fn ($any) => $any->where('queued_at', '>=', $since)->orWhere(fn ($now) => $now->whereNull('queued_at')->where('created_at', '>=', $since)))
            ->latest('id')->limit(20)->get();
        foreach ($messages as $message) {
            $lines->push(['at' => $message->queued_at ?? $message->created_at, 'kind' => 'announcement', 'who' => null, 'text' => $message->subject, 'url' => route('groups.show', $group->slug)]);
        }

        // People are named only where the group shows its list to this person.
        if ($group->showsMembersTo($viewer)) {
            $joined = $group->activeMemberships()->with('user:id,name')->where('joined_at', '>=', $since)->whereNotIn('user_id', [...$hidden, $viewer->id])->latest('joined_at')->limit(20)->get();
            foreach ($joined as $membership) {
                /** @var GroupMembership $membership */
                $lines->push(['at' => $membership->joined_at, 'kind' => 'joined', 'who' => $membership->user->name, 'text' => '', 'url' => null]);
            }
        }

        return $lines->sortByDesc('at')->take(self::MOST)->map(fn (array $line) => [
            'kind' => $line['kind'],
            'who' => $line['who'],
            'text' => $line['text'],
            'url' => $line['url'],
            'when' => Conversations::when($line['at']),
        ])->values()->all();
    }
}
