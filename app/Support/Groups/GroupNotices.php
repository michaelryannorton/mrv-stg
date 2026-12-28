<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\GroupApplication;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\GroupTopic;
use App\Models\GroupTopicRead;
use App\Models\ModerationLog;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupApplicationMail;
use App\Notifications\GroupDigestMail;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupMessageMail;
use App\Notifications\GroupReplyMail;
use App\Support\Emails\EmailSwitches;
use App\Support\Emails\EmailWording;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Email from groups, about events, replies and from their leaders: what is queued, who still wants it when it is due, and how much goes out. Nothing is sent
 * from a web request. A scheduled command sends a few at a time, within a daily limit. News that an event is off, moved or
 * changed may go past that limit, by a fixed number of its own.
 */
class GroupNotices
{
    /** What a person can choose for one group. */
    public const LEVELS = ['all', 'changes', 'none'];

    /** What still goes to someone who chose changes only: anything that alters their plans. */
    private const CHANGE_KINDS = ['moved_up', 'offered', 'offer_lapsed', 'approved_waiting', 'not_approved', 'postponed', 'rescheduled', 'changed', 'changed_series', 'cancelled', 'cancelled_series', 'restored', 'message', 'waiver_changed'];

    /** An announcement still unsent after this long is old news and is dropped. */
    private const ANNOUNCEMENT_DAYS = 7;

    /** The answers of people who mean to come: they read and receive what is said about an event. */
    public const COMING = ['going', 'waitlisted', 'interested'];

    /** Those told that an event has changed or is off, which includes someone still waiting to be approved. */
    public const TOLD_OF_CHANGES = [...self::COMING, 'requested'];

    /** Tries before giving up, each waiting longer than the last: 5, 20, 45, 80 and 125 minutes, about four and a half hours. */
    private const ATTEMPTS = 6;

    /** This many failures in a row and the run stops: the mail service is likely down, and the rest can wait. */
    private const FAILURES_IN_A_ROW = 3;

    /** What a person who chose the summary gets in it, and not alone. What changes their own plans always comes alone. */
    private const DIGEST_KINDS = ['new_event', 'new_topic', 'reply', 'announcement', 'mention'];

    /** The summary goes out from this hour of the Pacific day. */
    private const DIGEST_HOUR = 8;

    /** @param  iterable<int>  $userIds */
    public static function queue(Event $event, iterable $userIds, string $kind, ?string $note = null): void
    {
        if ($event->status === 'draft' || ! $event->stillAhead()) {
            return;
        }

        foreach ($userIds as $userId) {
            // Several changes before the message goes make one message; the latest note is the one sent.
            $notice = GroupNotice::firstOrCreate(['event_id' => $event->id, 'user_id' => $userId, 'kind' => $kind, 'outcome' => null], ['note' => $note]);
            if ($note !== null && $notice->note !== $note) {
                $notice->update(['note' => $note]);
            }
        }
    }

    /**
     * Tells a group's owner and co-organizers that someone asked to join, as each of them has chosen: every request, only
     * the first when none was waiting, or none.
     */
    public static function queueApplicationReceived(GroupApplication $application): void
    {
        $group = $application->group;
        $firstWaiting = $group->applications()->where('status', GroupApplication::PENDING)->where('id', '!=', $application->id)->doesntExist();
        $group->activeMemberships()->whereIn('role', GroupMembership::LEADERS)->get()->each(function (GroupMembership $leader) use ($application, $group, $firstWaiting) {
            $wanted = match ($leader->join_request_mail) {
                'none' => false,
                'first' => $firstWaiting,
                default => true,
            };
            if ($wanted) {
                GroupNotice::create(['community_group_id' => $group->id, 'group_application_id' => $application->id, 'user_id' => $leader->user_id, 'kind' => 'application_received']);
            }
        });
    }

    /** Tells the person who asked that their request was approved or not approved. */
    public static function queueApplicationDecided(GroupApplication $application, string $kind): void
    {
        if ($application->user_id !== null) {
            GroupNotice::create(['community_group_id' => $application->community_group_id, 'group_application_id' => $application->id, 'user_id' => $application->user_id, 'kind' => $kind]);
        }
    }

    /** The group's welcome message to someone who has just joined, when the group has one and is open to its members. */
    public static function queueWelcome(CommunityGroup $group, User $user): void
    {
        if ($group->status === 'active' && filled($group->welcome_message)) {
            GroupNotice::create(['community_group_id' => $group->id, 'user_id' => $user->id, 'kind' => 'welcome']);
        }
    }

    /** @param  iterable<int>  $userIds */
    public static function queueMessage(GroupMessage $message, iterable $userIds): void
    {
        $kind = $message->event_id === null ? 'announcement' : 'message';
        foreach ($userIds as $userId) {
            GroupNotice::create(['event_id' => $message->event_id, 'group_message_id' => $message->id, 'user_id' => $userId, 'kind' => $kind]);
        }
    }

    /**
     * Tells a group's members of an event when it is first published: once for a repeating one, and not of one that
     * only those invited may know of, who are invited instead.
     */
    public static function announceNew(CommunityGroup $group, Event $event, User $by): void
    {
        if ($group->status !== 'active' || $event->status !== 'scheduled' || $event->editorial_status === 'rejected'
            || ! $event->stillAhead() || $event->settings?->invite_only) {
            return;
        }

        $dates = $event->group_series_id === null ? [$event->id]
            : Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $event->group_series_id)->pluck('id')->all();
        $told = GroupNotice::where('kind', 'new_event')->whereIn('event_id', $dates)->pluck('user_id');
        $members = $group->activeMemberships()->where('new_event_email', true)->where('user_id', '!=', $by->id)
            ->whereNotIn('user_id', $told)->pluck('user_id');
        foreach ($members as $userId) {
            GroupNotice::create(['event_id' => $event->id, 'user_id' => $userId, 'kind' => 'new_event']);
        }
    }

    /**
     * Tells whoever started a conversation, and whoever replied in it, that someone else has replied. One email stands
     * for all the replies until the person opens the conversation again.
     */
    public static function queueReply(GroupTopic $topic, ?int $replierId, ?int $hasSeen = null): void
    {
        $replier = $replierId === null ? null : User::find($replierId);
        $skip = $replier === null ? [] : Blocks::hiddenFrom($replier);
        $people = Conversations::shown($topic->replies(), [])->whereNotNull('author_id')->pluck('author_id')
            ->push($topic->author_id)->filter()->unique()->reject(fn (int $id) => $id === $replierId || $id === $hasSeen || in_array($id, $skip, true));

        foreach ($people as $userId) {
            $earlier = GroupNotice::where('kind', 'reply')->where('group_topic_id', $topic->id)->where('user_id', $userId);
            if ((clone $earlier)->whereNull('outcome')->exists()) {
                continue;
            }
            $sent = (clone $earlier)->where('outcome', 'sent')->latest('done_at')->first();
            $opened = GroupTopicRead::where('user_id', $userId)->where('group_topic_id', $topic->id)->first()?->read_at;
            if ($sent !== null && ($opened === null || $opened->lt($sent->done_at))) {
                continue;
            }
            GroupNotice::create(['group_topic_id' => $topic->id, 'user_id' => $userId, 'kind' => 'reply']);
        }
    }

    /**
     * Tells whoever runs the place a conversation was started in: the hosts of its event (or whoever scheduled it), or
     * else the group's owner and co-organizers.
     */
    public static function queueNewTopic(GroupTopic $topic, ?int $hasSeen = null): void
    {
        $author = $topic->author_id === null ? null : User::find($topic->author_id);
        $skip = $author === null ? [] : Blocks::hiddenFrom($author);
        $people = self::runners($topic)->unique()->reject(fn (int $id) => $id === $topic->author_id || $id === $hasSeen || in_array($id, $skip, true));

        foreach ($people as $userId) {
            GroupNotice::firstOrCreate(['group_topic_id' => $topic->id, 'user_id' => $userId, 'kind' => 'new_topic']);
        }
    }

    /**
     * Tells every other member that a leader wrote to everyone in a conversation. The notice stands for the topic, and
     * a member who has opened the topic since is not sent it. Those blocked either way with the writer are left out.
     */
    public static function queueMention(GroupTopic $topic, User $author): void
    {
        $skip = Blocks::hiddenFrom($author);
        $people = $topic->group->activeMemberships()->where('user_id', '!=', $author->id)->pluck('user_id')
            ->reject(fn (int $id) => in_array($id, $skip, true));

        foreach ($people as $userId) {
            GroupNotice::firstOrCreate(['group_topic_id' => $topic->id, 'user_id' => $userId, 'kind' => 'mention']);
        }
    }

    /** @return Collection<int, int> */
    private static function runners(GroupTopic $topic): Collection
    {
        if ($topic->event_id === null) {
            return $topic->group->activeMemberships()->whereIn('role', ['owner', 'co_organizer'])->pluck('user_id');
        }
        $event = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->find($topic->event_id);
        if ($event === null) {
            return collect();
        }
        $hosts = EventHosts::for($event)->where('role', 'host')->where('status', 'accepted')->pluck('user_id');

        return $hosts->isEmpty() ? collect([$event->created_by_user_id])->filter()->values() : $hosts->values();
    }

    /**
     * The people going or waiting who have not accepted the waiver as it reads now, told once. Where a notice for the event
     * is already waiting for them, it is the same one.
     */
    public static function queueWaiverChanged(Event $event, ?User $by = null, ?string $note = null): int
    {
        $accepted = EventQuestions::acceptedBy($event);
        if ($accepted === null) {
            return 0;
        }
        $ids = $event->responses()->whereIn('answer', ['going', 'waitlisted'])->whereNotIn('user_id', $accepted)
            ->when($by, fn ($query) => $query->where('user_id', '!=', $by->id))->pluck('user_id');
        self::queue($event, $ids, 'waiver_changed', $note);

        return $ids->count();
    }

    /**
     * The same for several dates of a series whose waiver changed together: each person is told once, about the first of
     * them that they answered.
     *
     * @param  iterable<Event>  $events  in date order
     */
    public static function queueWaiverChangedSeries(iterable $events, ?User $by = null, ?string $note = null): int
    {
        $told = [];
        foreach ($events as $event) {
            $accepted = EventQuestions::acceptedBy($event);
            if ($accepted === null) {
                continue;
            }
            $ids = $event->responses()->whereIn('answer', ['going', 'waitlisted'])->whereNotIn('user_id', $accepted)
                ->when($by, fn ($query) => $query->where('user_id', '!=', $by->id))
                ->whereNotIn('user_id', $told)->pluck('user_id')->all();
            self::queue($event, $ids, 'waiver_changed', $note);
            $told = [...$told, ...$ids];
        }

        return count($told);
    }

    /** Whether a waiver notice for this event has gone out, or been queued, within a day. */
    public static function waiverNoticeRecent(Event $event): bool
    {
        return GroupNotice::where('event_id', $event->id)->where('kind', 'waiver_changed')->where('created_at', '>', now()->subDay())->exists();
    }

    /** Tells the people who had said they might come. The person who made the change is not told of it. */
    public static function queueForAnswered(Event $event, string $kind, ?User $by = null, bool $roomOnly = false): void
    {
        self::queue($event, $event->responses()->whereIn('answer', self::TOLD_OF_CHANGES)
            ->when($by, fn ($query) => $query->where('user_id', '!=', $by->id))
            // A change of address or room is not news to someone taking part online.
            ->when($roomOnly && EventAdmissions::hybrid($event), fn ($query) => $query->where('mode', '!=', 'online'))
            ->pluck('user_id'), $kind);
    }

    /** Asking someone to host. It goes even for a draft, which only they and the leaders can open. */
    public static function queueInvitation(Event $event, int $userId): void
    {
        if ($event->start_at->isFuture()) {
            GroupNotice::firstOrCreate(['event_id' => $event->id, 'user_id' => $userId, 'kind' => 'host_asked', 'outcome' => null]);
        }
    }

    /** Tells whoever runs the event that someone is waiting to be approved: its hosts, or whoever scheduled it. */
    public static function queueRequest(Event $event): void
    {
        $hosts = EventHosts::for($event)->where('role', 'host')->where('status', 'accepted')->pluck('user_id');
        self::queue($event, $hosts->isEmpty() ? array_filter([$event->created_by_user_id]) : $hosts, 'asks_to_come');
    }

    public static function queueInvited(Event $event, int $userId): void
    {
        self::queue($event, [$userId], 'invited');
    }

    /**
     * One message for a change to several dates: each person hears once, about the first of them that they answered.
     *
     * @param  iterable<Event>  $events  in date order
     * @param  list<int>  $roomOnly  ids of the dates where only the address or room changed, which is not news to someone online
     */
    public static function queueForSeries(iterable $events, string $kind, ?User $by = null, array $roomOnly = []): void
    {
        $told = [];
        foreach ($events as $event) {
            $userIds = $event->responses()->whereIn('answer', self::TOLD_OF_CHANGES)
                ->when($by, fn ($query) => $query->where('user_id', '!=', $by->id))
                ->when(in_array($event->id, $roomOnly, true) && EventAdmissions::hybrid($event), fn ($query) => $query->where('mode', '!=', 'online'))
                ->whereNotIn('user_id', $told)->pluck('user_id')->all();
            self::queue($event, $userIds, $kind);
            $told = [...$told, ...$userIds];
        }
    }

    /** A postponed event has a date again. News of the postponement that has not gone is no longer wanted. */
    public static function rescheduled(Event $event, ?User $by = null): void
    {
        GroupNotice::where('event_id', $event->id)->where('kind', 'postponed')->whereNull('outcome')->update(['outcome' => 'skipped', 'done_at' => now()]);
        self::queueForAnswered($event, 'rescheduled', $by);
    }

    /** Cancelled and put back before anyone was told: there is nothing to tell them. */
    public static function restored(Event $event, ?User $by = null): void
    {
        $untold = GroupNotice::where('event_id', $event->id)->where('kind', 'cancelled')->whereNull('outcome');
        $spared = (clone $untold)->pluck('user_id');
        $untold->update(['outcome' => 'skipped', 'done_at' => now()]);

        // Nor has anyone heard of this date's cancellation whose message about the whole series is still waiting.
        $spared = $spared->concat(self::carryOn($event));

        self::queue($event, $event->responses()->whereIn('answer', self::TOLD_OF_CHANGES)
            ->whereNotIn('user_id', $spared)
            ->when($by, fn ($query) => $query->where('user_id', '!=', $by->id))
            ->pluck('user_id'), 'restored');
    }

    /** A date is put back before the news that a series ended has gone: it goes with the next cancelled date instead. */
    private static function carryOn(Event $event): Collection
    {
        $waiting = GroupNotice::where('event_id', $event->id)->where('kind', 'cancelled_series')->whereNull('outcome')->get();
        foreach ($waiting as $notice) {
            $next = Event::withoutGlobalScope(Event::PUBLIC_ONLY)
                ->where('group_series_id', $event->group_series_id)->where('series_index', '>', $event->series_index)->where('status', 'cancelled')
                ->whereHas('responses', fn ($query) => $query->where('user_id', $notice->user_id)->whereIn('answer', self::TOLD_OF_CHANGES))
                ->orderBy('series_index')->first();
            $next ? $notice->update(['event_id' => $next->id]) : $notice->update(['outcome' => 'skipped', 'done_at' => now()]);
        }

        return $waiting->pluck('user_id');
    }

    /** The day before, to the people going who said so before then; someone who has just answered is not reminded. */
    public static function queueReminders(): void
    {
        $now = now()->utc();
        $events = Event::withoutGlobalScope(Event::PUBLIC_ONLY)
            ->whereNotNull('community_group_id')
            ->where('status', 'scheduled')
            ->where('start_at', '>', $now)
            ->where('start_at', '<=', $now->copy()->addDay())
            ->get();

        foreach ($events as $event) {
            $going = $event->responses()->where('answer', 'going')->where('updated_at', '<=', $event->start_at->copy()->subDay())->pluck('user_id');
            foreach ($going as $userId) {
                GroupNotice::firstOrCreate(
                    ['event_id' => $event->id, 'user_id' => $userId, 'kind' => 'reminder', 'about_start' => $event->start_at],
                );
            }
        }
    }

    public static function hasWaiting(): bool
    {
        return self::due()->exists() || self::scheduledDue()->exists() || (self::digestHourHasCome() && self::digestDue()->exists());
    }

    /**
     * How many messages that could have been sent by $now have waited since before $before. The sender runs every five minutes,
     * so a count above zero an hour after they were made means it has stopped, or the day's limit holds them (the status check).
     */
    public static function waitingSince(CarbonInterface $now, CarbonInterface $before): int
    {
        return self::due($now)->where('created_at', '<', $before)->count();
    }

    /** Messages given up on after every try, since $since. */
    public static function failedSince(CarbonInterface $since): int
    {
        return GroupNotice::where('outcome', 'failed')->where('done_at', '>=', $since)->count();
    }

    /** Waiting, not holding back after a failed send or for quiet hours, and not one for a summary. */
    private static function due(?CarbonInterface $now = null): Builder
    {
        return self::unheld($now)->whereNot(fn (Builder $query) => $query->whereIn('kind', self::DIGEST_KINDS)
            ->whereIn('user_id', UserProfile::where('email_digest', true)->select('user_id')));
    }

    /** What is for a summary and is not being held. */
    private static function digestDue(): Builder
    {
        return self::unheld()->whereIn('kind', self::DIGEST_KINDS)
            ->whereIn('user_id', UserProfile::where('email_digest', true)->select('user_id'));
    }

    private static function unheld(?CarbonInterface $now = null): Builder
    {
        $now ??= now();

        return GroupNotice::whereNull('outcome')->where(fn (Builder $query) => $query->whereNull('retry_at')->orWhere('retry_at', '<=', $now));
    }

    private static function digestHourHasCome(): bool
    {
        return now(GroupEvents::ZONE)->hour >= self::DIGEST_HOUR;
    }

    /** Announcements written for a time that has come. */
    private static function scheduledDue(): Builder
    {
        return GroupMessage::waiting()->where('send_at', '<=', now());
    }

    /**
     * Queues the email of each announcement whose time has come. One that can no longer go, because the group is paused
     * or archived or its writer may no longer send, is cancelled: it stays in the leaders' queue and nobody is told.
     *
     * @return int how many were released
     */
    public static function releaseScheduled(): int
    {
        $released = 0;
        foreach (self::scheduledDue()->with(['group', 'author'])->orderBy('send_at')->get() as $message) {
            $group = $message->group;
            $author = $message->author;
            $may = $group !== null && $author !== null && $group->status === 'active' && $group->messages_paused_at === null
                && GroupRules::for($group, $author)->sendsMessages();
            if (! $may) {
                GroupMessages::cancel($message, 'cannot_go');
                if ($group !== null) {
                    ModerationLog::record('message_cancelled', $group, null, $message->author_id, $message->subject);
                }

                continue;
            }
            DB::transaction(function () use ($message, $group, $author) {
                $message->update(['queued_at' => now()]);
                self::queueMessage($message, GroupMessages::recipients($group, null, $author));
            });
            $released++;
        }

        return $released;
    }

    /** @return int how many were sent */
    public static function send(): int
    {
        if (! config('groups.enabled')) {
            return 0;
        }

        self::releaseScheduled();

        $dayStart = now('America/Los_Angeles')->startOfDay()->setTimezone(config('app.timezone'));
        // A summary counts once, however many items it holds.
        $left = config('groups.mail_daily_limit') - GroupNotice::where('outcome', 'sent')->where('in_digest', false)->where('done_at', '>=', $dayStart)->count();
        $onlyUrgent = $left <= 0;
        if ($onlyUrgent) {
            if (self::hasWaiting()) {
                Log::warning('Event email: the daily limit is reached, and messages are waiting.');
            }
            $left += config('groups.mail_daily_extra_for_changes');
            if ($left <= 0) {
                return 0;
            }
        }
        $limit = min($left, config('groups.mail_per_run'));
        $sent = 0;
        $failures = 0;

        // What changes a person's plans goes first, so that a limit holds back confirmations and reminders before it.
        $waiting = self::due()
            ->when($onlyUrgent, fn (Builder $query) => $query->whereIn('kind', QuietHours::URGENT_KINDS))
            ->orderByRaw("case kind when 'cancelled' then 0 when 'cancelled_series' then 0 when 'postponed' then 0 when 'rescheduled' then 1 when 'host_asked' then 2 when 'changed' then 1 when 'changed_series' then 1 when 'restored' then 1 when 'message' then 2 when 'asks_to_come' then 2 when 'approved_waiting' then 3 when 'not_approved' then 3 when 'invited' then 4 when 'moved_up' then 3 when 'offered' then 2 when 'offer_lapsed' then 3 when 'confirmed' then 4 when 'reminder' then 5 when 'announcement' then 6 when 'application_approved' then 3 when 'application_declined' then 3 when 'application_received' then 6 when 'new_event' then 7 when 'new_topic' then 8 when 'mention' then 7 when 'reply' then 8 else 9 end")
            ->orderBy('id')
            ->limit($limit * 5)
            ->with('user.profile')
            ->get();

        foreach ($waiting as $notice) {
            if ($sent >= $limit || $failures >= self::FAILURES_IN_A_ROW) {
                break;
            }
            // In the person's quiet hours it is held until they end, unless it is news about an event that is near.
            $resume = QuietHours::endsAt($notice->user->profile, now());
            if ($resume !== null && ! QuietHours::urgent($notice, now())) {
                $notice->update(['retry_at' => $resume]);

                continue;
            }
            $mail = self::mailFor($notice);
            if ($mail === null) {
                $notice->update(['outcome' => 'skipped', 'done_at' => now()]);

                continue;
            }
            try {
                $notice->user->notify($mail);
                $notice->update(['outcome' => 'sent', 'done_at' => now()]);
                $sent++;
                $failures = 0;
            } catch (\Throwable $e) {
                self::failed($notice, $e);
                $failures++;
            }
        }

        return $sent + (! $onlyUrgent && $failures < self::FAILURES_IN_A_ROW ? self::sendDigests($limit - $sent) : 0);
    }

    private static function failed(GroupNotice $notice, \Throwable $e): void
    {
        $attempts = $notice->attempts + 1;
        $gaveUp = $attempts >= self::ATTEMPTS;
        $notice->update([
            'attempts' => $attempts,
            'retry_at' => now()->addMinutes(5 * $attempts * $attempts),
            'outcome' => $gaveUp ? 'failed' : null,
            'done_at' => $gaveUp ? now() : null,
        ]);
        Log::error("Event email {$notice->id} failed: {$e->getMessage()}");
    }

    /**
     * One email each, from the summary hour, to those who chose it: what is waiting for them, as the single emails
     * would have said it, with what no longer applies left out. Held to the end of the person's quiet hours.
     *
     * @return int how many summaries were sent
     */
    private static function sendDigests(int $budget): int
    {
        if ($budget <= 0 || ! self::digestHourHasCome()) {
            return 0;
        }
        $sent = 0;
        foreach (self::digestDue()->orderBy('id')->pluck('user_id')->unique()->take($budget) as $userId) {
            $user = User::with('profile')->find($userId);
            $notices = self::digestDue()->where('user_id', $userId)->orderBy('id')->get();
            $resume = QuietHours::endsAt($user?->profile, now());
            if ($resume !== null) {
                self::digestDue()->where('user_id', $userId)->update(['retry_at' => $resume]);

                continue;
            }
            $items = [];
            $settings = [];
            $ready = [];
            foreach ($notices as $notice) {
                $mail = self::mailFor($notice);
                if ($mail === null) {
                    $notice->update(['outcome' => 'skipped', 'done_at' => now()]);

                    continue;
                }
                $item = self::digestItem($notice, $mail);
                $items[] = $item['item'];
                $settings[$item['item']['group']] ??= $item['settings'];
                $ready[] = $notice;
            }
            if ($ready === []) {
                continue;
            }
            try {
                $user->notify(new GroupDigestMail($items, $settings, route('profile.edit')));
                foreach ($ready as $index => $notice) {
                    $notice->update(['outcome' => 'sent', 'done_at' => now(), 'in_digest' => $index > 0]);
                }
                $sent++;
            } catch (\Throwable $e) {
                foreach ($ready as $notice) {
                    self::failed($notice, $e);
                }
            }
        }

        return $sent;
    }

    /** @return array{item: array{kind: string, group: string, title: string, url: string}, settings: string} */
    private static function digestItem(GroupNotice $notice, GroupEventMail|GroupMessageMail|GroupReplyMail $mail): array
    {
        [$title, $url] = match (true) {
            $mail instanceof GroupEventMail => [$mail->title, $mail->eventUrl],
            $mail instanceof GroupReplyMail => [$mail->title, $mail->topicUrl],
            default => [$mail->subjectLine, $mail->pageUrl],
        };

        return ['item' => ['kind' => $notice->kind, 'group' => $mail->groupName, 'title' => $title, 'url' => $url], 'settings' => $mail->settingsUrl];
    }

    /** Drops what is waiting of one kind, because an administrator switched that email off or on again. */
    public static function dropWaiting(string $kind): void
    {
        GroupNotice::whereNull('outcome')->where('kind', $kind)->get()
            ->reject(fn (GroupNotice $notice) => self::isApproval($notice))
            ->each(fn (GroupNotice $notice) => $notice->update(['outcome' => 'skipped', 'done_at' => now()]));
    }

    /** "You are going" is also how a person hears that a leader approved their request, which is sent in any case. */
    private static function isApproval(GroupNotice $notice): bool
    {
        return $notice->kind === 'confirmed'
            && EventResponse::where('event_id', $notice->event_id)->where('user_id', $notice->user_id)->whereNotNull('approved_at')->exists();
    }

    /** The message as it stands now, or null when it no longer applies or is not wanted. */
    private static function mailFor(GroupNotice $notice): GroupEventMail|GroupMessageMail|GroupReplyMail|GroupApplicationMail|null
    {
        if ($notice->user->isSuspended() || (EmailSwitches::isOff($notice->kind) && ! self::isApproval($notice))) {
            return null;
        }
        if ($notice->kind === 'welcome') {
            return self::welcomeMail($notice);
        }
        if ($notice->group_application_id !== null) {
            return self::applicationMail($notice);
        }
        if ($notice->group_topic_id !== null) {
            return self::conversationMail($notice);
        }
        if ($notice->group_message_id !== null) {
            return self::writtenMail($notice);
        }

        $event = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('group')->find($notice->event_id);
        $group = $event?->group;
        // A draft group is not yet open to its members, and an archived one has stopped meeting.
        if ($group === null || $group->status !== 'active' || ! $event->stillAhead()) {
            return null;
        }
        if ($notice->kind === 'host_asked') {
            return self::invitationMail($notice, $event, $group);
        }
        if ($notice->kind === 'invited') {
            return self::invitedMail($notice, $event, $group);
        }
        if ($notice->kind === 'members_only') {
            return self::membersOnlyMail($notice, $event, $group);
        }
        if ($notice->kind === 'new_event') {
            return self::newEventMail($notice, $event, $group);
        }
        $should = match ($notice->kind) {
            'cancelled', 'cancelled_series' => 'cancelled',
            'postponed' => 'postponed',
            default => 'scheduled',
        };
        if ($event->status !== $should) {
            return null;
        }

        $membership = $group->membershipFor($notice->user);
        if ($membership === null) {
            return self::outsiderMail($notice, $event, $group);
        }
        if (! self::wants($notice->user, $membership, $notice->kind)) {
            return null;
        }

        if ($notice->kind === 'asks_to_come') {
            // Only while someone is still waiting, and only to someone who can still answer them.
            return $event->responses()->where('answer', 'requested')->exists() && GroupRules::for($group, $notice->user)->managesEvent($event)
                ? self::eventMail('asks_to_come', $event, $group, $membership)
                : null;
        }

        return self::stillApplies($notice, $event) ? self::eventMail($notice->kind, $event, $group, $membership, note: $notice->note) : null;
    }

    /** Does the person's own answer still make this news theirs? */
    private static function stillApplies(GroupNotice $notice, Event $event): bool
    {
        $answer = $event->responses()->where('user_id', $notice->user_id)->value('answer');
        $applies = match ($notice->kind) {
            'confirmed', 'moved_up', 'reminder' => $answer === 'going',
            'approved_waiting' => $answer === 'waitlisted',
            'offer_lapsed' => $answer === 'declined',
            'offered' => $answer === 'waitlisted' && $event->responses()->where('user_id', $notice->user_id)->whereNotNull('offered_at')->exists(),
            'not_approved' => $answer === 'not_approved',
            default => in_array($answer, self::TOLD_OF_CHANGES, true),
        };

        return $applies && ($notice->kind !== 'reminder' || $notice->about_start->equalTo($event->start_at));
    }

    /**
     * To someone outside the group about an event they answered: only while it is still public, and not after they
     * turned email off.
     */
    private static function outsiderMail(GroupNotice $notice, Event $event, CommunityGroup $group): ?GroupEventMail
    {
        if (! self::reaches($notice->user, $group) || $notice->kind === 'asks_to_come'
            || PublicGroupEvent::find($group, $event->uuid) === null || ! self::stillApplies($notice, $event)) {
            return null;
        }

        return self::eventMail($notice->kind, $event, $group, null, $notice->user, $notice->note);
    }

    /** The one message that goes after an event stops being public: that the person's answer was taken back. */
    private static function membersOnlyMail(GroupNotice $notice, Event $event, CommunityGroup $group): ?GroupEventMail
    {
        if (! self::reaches($notice->user, $group)) {
            return null;
        }

        return new GroupEventMail(
            'members_only',
            $group->name,
            $event->title,
            GroupEvents::when($event),
            null,
            route('groups.index'),
            Outsiders::settingsLink($notice->user),
            outsider: true,
        );
    }

    private static function reaches(User $user, CommunityGroup $group): bool
    {
        return $user->profile?->event_email !== false && ! Outsiders::banned($group, $user);
    }

    /** No street address or online link: those stay on the page, which asks who is looking. */
    private static function eventMail(string $kind, Event $event, CommunityGroup $group, ?GroupMembership $membership, ?User $outsider = null, ?string $note = null): GroupEventMail
    {
        return new GroupEventMail(
            $kind,
            $group->name,
            $event->title,
            GroupEvents::when($event),
            $event->location_name_override,
            route('groups.events.show', [$group->slug, $event->uuid]),
            $membership ? self::settingsLink($membership) : Outsiders::settingsLink($outsider),
            outsider: $membership === null,
            note: $note,
        );
    }

    /** A request made to one person: only the switch for all groups holds it back. */
    private static function invitationMail(GroupNotice $notice, Event $event, CommunityGroup $group): ?GroupEventMail
    {
        $membership = $group->membershipFor($notice->user);
        if ($membership === null || $event->status === 'cancelled' || $notice->user->profile?->event_email === false
            || EventHosts::invitation($event, $notice->user) === null) {
            return null;
        }

        return self::eventMail('host_asked', $event, $group, $membership);
    }

    /** An invitation is one person asking another, so only the switches for email from groups hold it back. */
    private static function invitedMail(GroupNotice $notice, Event $event, CommunityGroup $group): ?GroupEventMail
    {
        $membership = $group->membershipFor($notice->user);
        if ($membership === null || $event->status !== 'scheduled' || $membership->event_email === 'none'
            || $notice->user->profile?->event_email === false || ! EventInvites::for($event)->where('user_id', $notice->user_id)->exists()) {
            return null;
        }

        return self::eventMail('invited', $event, $group, $membership);
    }

    /** Not to someone who has answered it, or another date of it, already, or who may no longer know of it. */
    private static function newEventMail(GroupNotice $notice, Event $event, CommunityGroup $group): ?GroupEventMail
    {
        $membership = $group->membershipFor($notice->user);
        if ($membership === null || ! $membership->new_event_email || $notice->user->profile?->event_email === false
            || $event->status !== 'scheduled' || $event->editorial_status === 'rejected'
            || ! EventInvites::sees($group, $event, $notice->user)
            || self::answeredAnyDate($event, $notice->user_id)) {
            return null;
        }
        $mail = self::eventMail('new_event', $event, $group, $membership);
        // A place that is told only to those going is not in an email to someone who has not answered.
        if ($event->settings?->hide_location) {
            $mail->place = null;
        }

        return $mail;
    }

    private static function answeredAnyDate(Event $event, int $userId): bool
    {
        $dates = $event->group_series_id === null ? [$event->id]
            : Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $event->group_series_id)->pluck('id');

        return EventResponse::whereIn('event_id', $dates)->where('user_id', $userId)->exists();
    }

    /** Of a new conversation or of a reply in one: only while the person may see it and has not read it. */
    private static function conversationMail(GroupNotice $notice): ?GroupReplyMail
    {
        $topic = GroupTopic::with('group')->find($notice->group_topic_id);
        $group = $topic?->group;
        if ($group === null || $group->status !== 'active' || $topic->removed_at !== null || $topic->held_at !== null) {
            return null;
        }
        $membership = $group->membershipFor($notice->user);
        if ($membership === null || ! $membership->reply_email || $notice->user->profile?->event_email === false) {
            return null;
        }
        $event = $topic->event_id === null ? null
            : Event::withoutGlobalScope(Event::PUBLIC_ONLY)->with('settings')->find($topic->event_id);
        $hidden = Blocks::hiddenFrom($notice->user);
        if (($topic->event_id !== null && $event === null) || ! Conversations::maySee($group, $event, $notice->user)
            || in_array($topic->author_id, $hidden, true) || ReportedItems::has($notice->user, 'topic', $topic->id)) {
            return null;
        }
        $opened = TopicReads::readAt($topic, $notice->user);
        $unread = $notice->kind === 'mention'
            // Written to everyone: still a member, and they have not been to look.
            ? $opened === null
            : ($notice->kind === 'new_topic'
            // Still one of those who run it, and they have not been to look.
            ? $opened === null && self::runners($topic)->contains($notice->user_id)
            : Conversations::shown($topic->replies(), $hidden, ReportedItems::of($notice->user, 'reply'))->where('author_id', '!=', $notice->user_id)
                ->when($opened, fn ($query) => $query->where('updated_at', '>', $opened))->exists());

        return $unread ? new GroupReplyMail(
            $group->name,
            $topic->title,
            route('groups.topics.show', [$group->slug, $topic->uuid]),
            self::settingsLink($membership),
            $notice->kind,
        ) : null;
    }

    private static function writtenMail(GroupNotice $notice): ?GroupMessageMail
    {
        $message = GroupMessage::with('group')->find($notice->group_message_id);
        $group = $message?->group;
        if ($group === null || $message->removed_at !== null || $message->cancelled_at !== null || $group->status !== 'active') {
            return null;
        }
        $membership = $group->membershipFor($notice->user);
        $outside = $membership === null;
        if ($outside ? $message->event_id === null || ! self::reaches($notice->user, $group) : ! self::wants($notice->user, $membership, $notice->kind)) {
            return null;
        }

        $event = null;
        if ($message->event_id !== null) {
            $event = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->find($message->event_id);
            $followUp = $message->audience === 'attended';
            if ($event === null || ($followUp ? ! GroupMessages::takesFollowUp($event) || $outside || ! GroupMessages::attendees($event)->contains($notice->user_id)
                : (! GroupMessages::takesMessages($event)
                    || ($outside && PublicGroupEvent::find($group, $event->uuid) === null)
                    || ! $event->responses()->where('user_id', $notice->user_id)->whereIn('answer', self::COMING)->exists()))) {
                return null;
            }
        } elseif (($message->queued_at ?? $message->created_at)->lt(now()->subDays(self::ANNOUNCEMENT_DAYS))) {
            return null;
        }

        return new GroupMessageMail(
            $group->name,
            $message->subject,
            $message->body,
            $event?->title,
            $event ? route('groups.events.show', [$group->slug, $event->uuid]) : route('groups.show', $group->slug),
            $outside ? Outsiders::settingsLink($notice->user) : self::settingsLink($membership),
            outsider: $outside,
        );
    }

    /**
     * The welcome as the group words it now, only to someone who is still a member and has not turned off what the
     * organizers send, and not long after they joined.
     */
    /**
     * A message about a request to join. To a leader, only while the request waits and the leader still leads and has not
     * since chosen none; to the person, only the outcome the message is about. Only the switch for all group email holds it back.
     */
    private static function applicationMail(GroupNotice $notice): ?GroupApplicationMail
    {
        $application = GroupApplication::with(['group', 'user'])->find($notice->group_application_id);
        $group = $application?->group;
        if ($group === null || $group->status !== 'active' || $notice->user->profile?->event_email === false) {
            return null;
        }
        $membership = $group->membershipFor($notice->user);

        return match ($notice->kind) {
            'application_received' => $application->isPending() && $application->user !== null && $membership !== null
                && in_array($membership->role, GroupMembership::LEADERS, true) && $membership->join_request_mail !== 'none'
                ? new GroupApplicationMail('received', $group->name, route('groups.applications.index', $group->slug), self::settingsLink($membership), MailText::plain($application->user->name))
                : null,
            'application_approved' => $application->status === 'approved' && $membership !== null
                ? new GroupApplicationMail('approved', $group->name, route('groups.show', $group->slug), self::settingsLink($membership))
                : null,
            'application_declined' => $application->status === 'declined' && $membership === null && ! Outsiders::banned($group, $notice->user)
                ? new GroupApplicationMail('declined', $group->name, route('groups.show', $group->slug), Outsiders::settingsLink($notice->user), null, filled($application->decline_message) ? MailText::plain($application->decline_message) : null, true)
                : null,
            default => null,
        };
    }

    private static function welcomeMail(GroupNotice $notice): ?GroupMessageMail
    {
        $group = CommunityGroup::find($notice->community_group_id);
        $membership = $group?->membershipFor($notice->user);
        if ($group === null || $group->status !== 'active' || blank($group->welcome_message) || $membership === null
            || $notice->created_at->lt(now()->subDays(self::ANNOUNCEMENT_DAYS)) || ! self::wants($notice->user, $membership, 'welcome')) {
            return null;
        }

        return new GroupMessageMail(
            $group->name,
            EmailWording::subject('group-welcome', ['group' => $group->name]),
            $group->welcome_message,
            null,
            route('groups.show', $group->slug),
            self::settingsLink($membership),
            welcome: true,
        );
    }

    private static function wants(User $user, GroupMembership $membership, string $kind): bool
    {
        if ($user->profile?->event_email === false) {
            return false;
        }

        // Announcements have their own choice; everything else is about an event.
        if ($kind === 'announcement' || $kind === 'welcome') {
            return $membership->announcement_email;
        }

        // A cancellation is the one message that keeps a person from travelling to an event that is not happening, so it
        // reaches someone who chose no event email too. Only the switch for all group email stops it.
        return match ($membership->event_email) {
            'none' => in_array($kind, ['cancelled', 'cancelled_series'], true),
            'changes' => in_array($kind, self::CHANGE_KINDS, true),
            default => true,
        };
    }

    /** Opens the choice for one group without signing in. Signed, so it works only as sent. */
    public static function settingsLink(GroupMembership $membership): string
    {
        return url(URL::signedRoute('groups.unsubscribe.show', ['membership' => $membership->id], absolute: false));
    }
}
