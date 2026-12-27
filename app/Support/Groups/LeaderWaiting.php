<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\Event;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Models\User;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\LimitHits;
use Illuminate\Database\Eloquent\Builder;

/**
 * What waits for a person in the groups they belong to: posts held for approval, questions from outside, reports and
 * requests to come to an event. Each line is there only if the screen it leads to would let the person in.
 */
class LeaderWaiting
{
    /** @return list<array{key: string, text: string, group: string, url: string, action: string}> */
    public static function for(User $user): array
    {
        $rows = [];
        foreach (Calendars::groupsFor($user) as $group) {
            $rules = GroupRules::for($group, $user);
            $add = function (string $what, int $count, string $one, string $many, string $url, string $action) use (&$rows, $group) {
                if ($count > 0) {
                    $rows[] = [
                        'key' => "{$group->slug}-{$what}",
                        'text' => $count === 1 ? $one : sprintf($many, $count),
                        'group' => $group->name,
                        'url' => $url,
                        'action' => $action,
                    ];
                }
            };

            if (Conversations::moderates($group, $user)) {
                $add('held', self::held($group), '1 post is waiting for approval', '%d posts are waiting for approval',
                    route('groups.moderation.index', $group->slug), 'Review');
            }
            if (in_array($rules->role(), GroupMembership::LEADERS, true)) {
                $add('questions', Questions::waiting($group, $user),
                    '1 question from someone outside the group', '%d questions from people outside the group',
                    route('groups.questions.index', $group->slug), 'Answer');
            }
            if (in_array($rules->role(), GroupMembership::LEADERS, true)) {
                $add('site-held', ContentHolds::queue()->where('community_group_id', $group->id)->where('status', ContentHold::PENDING)->count(),
                    '1 item is held for review', '%d items are held for review', route('groups.moderation.index', $group->slug), 'Review');
            }
            if (Conversations::moderates($group, $user)) {
                $add('limit-hits', LimitHits::repeated($group)->count(), '1 member keeps reaching the posting limit',
                    '%d members keep reaching the posting limit', route('groups.moderation.index', $group->slug), 'Read');
            }
            if ($rules->decidesJoins()) {
                $add('applications', Applications::waiting($group), '1 person has asked to join', '%d people have asked to join',
                    route('groups.applications.index', $group->slug), 'Read');
            }
            if ($rules->handlesReports()) {
                $reports = Report::where('community_group_id', $group->id)->where('admin_only', false)->whereIn('status', Report::WAITING)
                    // A report about oneself is not one's own to settle.
                    ->where(fn (Builder $q) => $q->whereNull('subject_user_id')->orWhere('subject_user_id', '!=', $user->id))
                    ->count();
                $add('reports', $reports, '1 report to read', '%d reports to read', route('groups.reports.index', $group->slug), 'Read');
            }

            // After an event, those who run it are asked who came, where an administrator has switched that on.
            if (AttendanceNotes::enabled($group)) {
                $ended = $group->events()->where('events.status', 'scheduled')->where('events.start_at', '<', now())->where('events.start_at', '>', now()->subDays(AttendanceNotes::DAYS + 3))
                    ->orderByDesc('start_at')->limit(5)->get();
                foreach ($ended as $event) {
                    if (AttendanceNotes::panel($group, $event, $user) !== null) {
                        $add("noted-{$event->uuid}", 1, "Note who came to {$event->title}", '', route('groups.events.show', [$group->slug, $event->uuid]), 'Note');
                    }
                }
            }

            $asking = $group->events()->upcoming()->where('events.status', 'scheduled')
                ->whereHas('responses', fn (Builder $q) => $q->where('answer', 'requested'))
                ->withCount(['responses as asking' => fn (Builder $q) => $q->where('answer', 'requested')])
                ->orderBy('start_at')->limit(5)->get()
                ->filter(fn (Event $event) => $rules->managesEvent($event));
            foreach ($asking as $event) {
                $add("asking-{$event->uuid}", (int) $event->asking, "1 person is asking to come to {$event->title}",
                    '%d people are asking to come to '.str_replace('%', '%%', $event->title),
                    route('groups.events.show', [$group->slug, $event->uuid]), 'Answer');
            }
        }

        return $rows;
    }

    public static function held(CommunityGroup $group): int
    {
        return GroupTopic::where('community_group_id', $group->id)->whereNotNull('held_at')->whereNull('removed_at')->count()
            + GroupReply::whereHas('topic', fn (Builder $t) => $t->where('community_group_id', $group->id)->whereNull('removed_at'))
                ->whereNotNull('held_at')->whereNull('removed_at')->count()
            + GroupPhoto::where('community_group_id', $group->id)->whereNotNull('held_at')->whereNull('removed_at')->count();
    }
}
