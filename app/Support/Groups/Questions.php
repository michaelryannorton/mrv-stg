<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupMembership;
use App\Models\GroupQuestion;
use App\Models\User;
use App\Notifications\GroupQuestionAnswered;
use App\Notifications\GroupQuestionReceived;
use App\Support\Safety\ContentHolds;

/**
 * "Contact the organizer" for a person outside a group (V2). Held on the site: neither side is given the other's
 * email address. The owner and co-organizers answer once, and the answer is emailed to the person.
 */
class Questions
{
    /** How many one person may send one group in a day. */
    private const PER_DAY = 3;

    /** Questions waiting for an answer, less any this leader reported and so no longer sees. */
    public static function waiting(CommunityGroup $group, User $viewer): int
    {
        return GroupQuestion::where('community_group_id', $group->id)->whereNull('replied_at')
            ->whereNotIn('id', ReportedItems::of($viewer, 'question'))->count();
    }

    /** May this person ask this group something? Members have its conversations instead. */
    public static function mayAsk(CommunityGroup $group, User $user, ?Event $event = null): bool
    {
        return Outsiders::is($group, $user)
            && ! Outsiders::banned($group, $user)
            && ($event !== null ? PublicGroupEvent::find($group, $event->uuid) !== null : PublicGroup::isListed($group));
    }

    /** Null when the person has sent as many as a day allows. */
    public static function ask(CommunityGroup $group, User $user, string $body, ?Event $event = null): ?GroupQuestion
    {
        $recent = GroupQuestion::where('community_group_id', $group->id)->where('user_id', $user->id)
            ->where('created_at', '>', now()->subDay())->count();
        if ($recent >= self::PER_DAY) {
            return null;
        }
        $question = GroupQuestion::create([
            'community_group_id' => $group->id, 'user_id' => $user->id, 'event_id' => $event?->id, 'body' => $body,
        ]);
        // A question the site holds is not mailed to the organizers; they are told when a reviewer approves it.
        if (! ContentHolds::screenRow('question', $question, $user, $group->id, $body)) {
            self::tellLeaders($group);
        }

        return $question;
    }

    /** Mails the owner and co-organizers that a question waits, unless they asked for no event mail. */
    public static function tellLeaders(CommunityGroup $group): void
    {
        $leaders = $group->activeMemberships()->whereIn('role', GroupMembership::LEADERS)->with('user.profile')->get()
            ->map(fn (GroupMembership $m) => $m->user)
            ->filter(fn (User $leader) => $leader->profile?->event_email !== false);
        foreach ($leaders as $leader) {
            self::send($leader, new GroupQuestionReceived($group->name, route('groups.questions.index', $group->slug)));
        }
    }

    public static function answer(GroupQuestion $question, User $leader, string $reply): void
    {
        $question->update(['reply' => $reply, 'replied_by' => $leader->id, 'replied_at' => now()]);
        self::send($question->user, new GroupQuestionAnswered($question->group->name, $question->body, $reply));
    }

    /** @return list<array<string, mixed>> what this person has asked the group, with any answer */
    public static function mine(CommunityGroup $group, ?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return GroupQuestion::where('community_group_id', $group->id)->where('user_id', $user->id)->latest('id')->limit(5)->get()
            ->map(fn (GroupQuestion $question) => ['id' => $question->id, 'body' => $question->body, 'reply' => $question->reply])
            ->all();
    }

    /** A mail service that is down does not lose the question or the answer, which are on the site. */
    private static function send(User $to, object $message): void
    {
        if ($to->isSuspended()) {
            return;
        }
        try {
            $to->notify($message);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
