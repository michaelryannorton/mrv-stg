<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What a group's leaders write: who it reaches, how often it may be sent, and how it is shown. */
class GroupMessages
{
    /** How many may be sent in how long: announcements for a group, and messages for one event. */
    private const LIMITS = ['announcement' => [3, 7 * 24], 'event' => [3, 24]];

    public static function rules(): array
    {
        return ['subject' => 'required|string|max:150', 'body' => 'required|string|max:2000'];
    }

    /** An event takes messages until it starts; a cancelled one too, so that its people can be told why. */
    public static function takesMessages(Event $event): bool
    {
        return $event->status !== 'draft' && $event->stillAhead();
    }

    /**
     * The people a message would go to, before their own choices about email are asked.
     *
     * @return list<int>
     */
    public static function recipients(CommunityGroup $group, ?Event $event, User $author, string $audience = 'coming'): array
    {
        // An event's message reaches everyone coming, members or not. A follow-up reaches those who came. An
        // announcement is for members.
        $people = match (true) {
            $event !== null && $audience === 'attended' => self::attendees($event)->reject(fn (int $id) => $id === $author->id),
            $event !== null => $event->responses()->whereIn('answer', GroupNotices::COMING)->where('user_id', '!=', $author->id)->pluck('user_id'),
            default => $group->activeMemberships()->where('user_id', '!=', $author->id)->pluck('user_id'),
        };

        return $people->values()->all();
    }

    /** Days after an event when its people may be sent a follow-up. */
    public const FOLLOW_UP_DAYS = 14;

    /** An event that has ended, within two weeks, and was not cancelled. */
    public static function takesFollowUp(Event $event): bool
    {
        return $event->status === 'scheduled' && $event->lastMoment()->isPast() && $event->lastMoment()->gt(now()->subDays(self::FOLLOW_UP_DAYS));
    }

    /**
     * Those checked in to the event; where nobody was, those who said they were going.
     *
     * @return Collection<int, int>
     */
    public static function attendees(Event $event): Collection
    {
        $came = EventCheckin::where('event_id', $event->id)->pluck('user_id');

        return $came->isNotEmpty() ? $came : $event->responses()->where('answer', 'going')->pluck('user_id');
    }

    /** Most announcements a group keeps at the top. */
    public const PINNED_MOST = 3;

    /** The soonest and the latest a message may be put off to. */
    public const SCHEDULE_FROM_MINUTES = 10;

    public const SCHEDULE_TO_DAYS = 60;

    /** Null when another may be sent now, or else when it may. A scheduled one that was cancelled before its time does not count. */
    public static function nextAllowed(CommunityGroup $group, ?Event $event): ?CarbonInterface
    {
        [$limit, $hours] = self::LIMITS[$event === null ? 'announcement' : 'event'];
        $recent = GroupMessage::where('community_group_id', $group->id)->where('event_id', $event?->id)
            ->where(fn ($any) => $any->whereNull('send_at')->orWhereNotNull('queued_at')->orWhereNull('removed_at'))->whereNull('cancelled_at')
            ->where('created_at', '>', now()->subHours($hours))->latest('created_at')->limit($limit)->pluck('created_at');

        return $recent->count() < $limit ? null : $recent->last()->copy()->addHours($hours);
    }

    /**
     * Null when the limit has been reached; the caller has already asked whether this person may send. With a time, an
     * announcement waits: its email is queued when the time comes (GroupNotices::releaseScheduled()).
     */
    public static function send(CommunityGroup $group, User $author, ?Event $event, array $data, ?CarbonInterface $at = null, string $audience = 'coming'): ?GroupMessage
    {
        return DB::transaction(function () use ($group, $author, $event, $data, $at, $audience) {
            $locked = CommunityGroup::whereKey($group->id)->lockForUpdate()->first();
            if ($locked->messages_paused_at !== null || self::nextAllowed($group, $event) !== null) {
                return null;
            }

            $message = GroupMessage::create([
                'community_group_id' => $group->id,
                'event_id' => $event?->id,
                'author_id' => $author->id,
                'subject' => $data['subject'],
                'body' => $data['body'],
                'send_at' => $at,
                'queued_at' => $at === null ? now() : null,
                'audience' => $audience,
            ]);
            if ($at === null) {
                GroupNotices::queueMessage($message, self::recipients($group, $event, $author, $audience));
            }

            return $message;
        });
    }

    /**
     * The moment a leader typed (Pacific time), as a time to send at; null for none. It must be at least ten minutes
     * ahead and no more than sixty days.
     */
    public static function sendTime(?string $typed): ?CarbonImmutable
    {
        if (blank($typed)) {
            return null;
        }
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $typed, GroupEvents::ZONE)->utc();
        if ($at->lt(now()->addMinutes(self::SCHEDULE_FROM_MINUTES)->subMinute()) || $at->gt(now()->addDays(self::SCHEDULE_TO_DAYS))) {
            throw ValidationException::withMessages(['send_at' => __('groups.refused.send_at_range', ['minutes' => self::SCHEDULE_FROM_MINUTES, 'days' => self::SCHEDULE_TO_DAYS])]);
        }

        return $at;
    }

    /** Whether a message is still waiting for its send time. */
    public static function isWaiting(GroupMessage $message): bool
    {
        return $message->send_at !== null && $message->queued_at === null && $message->cancelled_at === null && $message->removed_at === null;
    }

    /** Whether a message has been shown to the group: written for now, or its time came and its email was queued. */
    public static function isReleased(GroupMessage $message): bool
    {
        return $message->send_at === null || $message->queued_at !== null;
    }

    /**
     * What a group's senders have put off to a later time, soonest first. Others are not shown it.
     *
     * @return list<array{id: int, subject: string, body: string, author: string|null, when: string}>
     */
    public static function waiting(CommunityGroup $group, User $viewer): array
    {
        if (! self::sends($group, null, $viewer)) {
            return [];
        }

        return GroupMessage::waiting()->with('author:id,name')->where('community_group_id', $group->id)->whereNull('event_id')
            ->orderBy('send_at')->get()->map(fn (GroupMessage $message) => [
                'id' => $message->id,
                'subject' => $message->subject,
                'body' => $message->body,
                'author' => $message->author?->name,
                'when' => $message->send_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('dddd, MMMM D, h:mm A'),
            ])->all();
    }

    /**
     * What was put off and then called off, newest first, as the leaders' queue shows it. Nobody is told of a cancel.
     *
     * @return list<array{id: int, subject: string, body: string, author: string|null, when: string, cancelled: string, reason: string, canResume: bool}>
     */
    public static function cancelled(CommunityGroup $group, User $viewer): array
    {
        if (! self::sends($group, null, $viewer)) {
            return [];
        }
        $mayResume = self::mayResume($group);

        return GroupMessage::cancelled()->with('author:id,name')->where('community_group_id', $group->id)->whereNull('event_id')
            ->latest('cancelled_at')->latest('id')->limit(self::CANCELLED_SHOWN)->get()->map(fn (GroupMessage $message) => [
                'id' => $message->id,
                'subject' => $message->subject,
                'body' => $message->body,
                'author' => $message->author?->name,
                'when' => $message->send_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('dddd, MMMM D, h:mm A'),
                'cancelled' => $message->cancelled_at->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                'reason' => (string) $message->cancel_reason,
                'canResume' => $mayResume,
            ])->all();
    }

    /** How many cancelled announcements the queue lists. */
    public const CANCELLED_SHOWN = 20;

    /** A cancelled announcement can be put back only while its group is active and not paused for announcements. */
    public static function mayResume(CommunityGroup $group): bool
    {
        return $group->status === 'active' && $group->messages_paused_at === null;
    }

    /** Calls off a waiting announcement. It stays in the queue; no email, notice or alert goes to anyone. */
    public static function cancel(GroupMessage $message, string $reason): void
    {
        $message->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
        GroupNotice::where('group_message_id', $message->id)->whereNull('outcome')->update(['outcome' => 'skipped', 'done_at' => now()]);
    }

    /**
     * Puts a cancelled announcement back to wait for a new time, with the person who put it back as its sender. Null when
     * the limit on announcements has been reached.
     */
    public static function resume(GroupMessage $message, User $by, CarbonInterface $at): ?GroupMessage
    {
        return DB::transaction(function () use ($message, $by, $at) {
            $group = CommunityGroup::whereKey($message->community_group_id)->lockForUpdate()->first();
            if (self::nextAllowed($group, null) !== null) {
                return null;
            }
            $message->update(['cancelled_at' => null, 'cancel_reason' => null, 'author_id' => $by->id, 'send_at' => $at]);

            return $message;
        });
    }

    public static function remove(GroupMessage $message): void
    {
        $message->update(['removed_at' => now()]);
        GroupNotice::where('group_message_id', $message->id)->whereNull('outcome')->update(['outcome' => 'skipped', 'done_at' => now()]);
    }

    /** May this person read what was written? Announcements are for members; event messages for those who answered. */
    public static function mayRead(CommunityGroup $group, ?Event $event, User $user): bool
    {
        if (self::sends($group, $event, $user) || $user->hasRole('administrator')) {
            return true;
        }
        if ($group->membershipFor($user) === null) {
            return false;
        }

        return $event === null || $event->responses()->where('user_id', $user->id)->whereIn('answer', GroupNotices::COMING)->exists();
    }

    private static function sends(CommunityGroup $group, ?Event $event, User $user): bool
    {
        $rules = GroupRules::for($group, $user);

        return $event === null ? $rules->sendsMessages() : $rules->messagesEvent($event);
    }

    /** The messages shown on the group's page, or on one event's, newest first. */
    public static function view(CommunityGroup $group, ?Event $event, User $viewer): array
    {
        if (! self::mayRead($group, $event, $viewer)) {
            return [];
        }

        $sends = self::sends($group, $event, $viewer);
        $hidden = Blocks::hiddenFrom($viewer);
        $messages = GroupMessage::with('author:id,name')->where('community_group_id', $group->id)->where('event_id', $event?->id)
            ->released()->whereNull('removed_at')->whereNotIn('id', ReportedItems::of($viewer, 'message'))
            ->orderByRaw('case when pinned_at is null then 1 else 0 end')
            ->orderByRaw('coalesce(queued_at, created_at) desc')->latest('id')->limit($event === null ? 5 : 20)->get();
        // How the email went, for those who send; counts only, so nobody's choice is shown.
        $delivery = $sends
            ? GroupNotice::whereIn('group_message_id', $messages->pluck('id'))
                ->selectRaw('group_message_id, outcome, count(*) as total')->groupBy('group_message_id', 'outcome')->get()
            : collect();

        return $messages->map(function (GroupMessage $message) use ($viewer, $hidden, $sends, $delivery) {
            $mine = $delivery->where('group_message_id', $message->id);

            return [
                'id' => $message->id,
                'subject' => $message->subject,
                'body' => $message->body,
                'author' => in_array($message->author_id, $hidden, true) ? null : $message->author?->name,
                'made' => ($message->queued_at ?? $message->created_at)->copy()->setTimezone(GroupEvents::ZONE)->isoFormat('ll'),
                'delivery' => $sends ? [
                    'sent' => (int) $mine->where('outcome', 'sent')->sum('total'),
                    'waiting' => (int) $mine->whereNull('outcome')->sum('total'),
                ] : null,
                'canRemove' => $sends,
                'pinned' => $message->pinned_at !== null,
                'canPin' => $sends && $message->event_id === null,
                'canReport' => $message->author_id !== $viewer->id,
            ];
        })->all();
    }
}
