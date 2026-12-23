<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\GroupPhoto;
use App\Models\GroupQuestion;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReceived;
use Illuminate\Support\Facades\Log;

/** Filing a report: who it goes to, the copy kept of what was reported, and the notice to administrators. */
class Reports
{
    /** Past this many reports from visitors in an hour, no more are emailed one by one; the daily list carries them. */
    private const VISITOR_NOTICES_AN_HOUR = 10;

    /** A report about the group itself is about what its organizers put there, so it goes to administrators. */
    public function aboutGroup(CommunityGroup $group, User $reporter, array $data): Report
    {
        return $this->file($group, $reporter, $data, [
            'subject_type' => 'group',
            'admin_only' => true,
            'snapshot' => $group->only(['name', 'summary', 'description', 'welcome_message', 'rules', 'city', 'links']),
        ]);
    }

    /** A report about a member with a leading role goes to administrators, never to the group's leaders. */
    public function aboutMember(GroupMembership $membership, User $reporter, array $data): Report
    {
        return $this->file($membership->group, $reporter, $data, [
            'subject_type' => 'member',
            'subject_user_id' => $membership->user_id,
            'admin_only' => $membership->role !== 'member',
            'snapshot' => array_filter([
                'name' => $membership->user->name,
                'role' => GroupMembership::roleLabel($membership->role, 'en'),
                'group' => $membership->group->name,
                'city' => $membership->user->profile?->city,
                'description' => $membership->user->profile?->bio,
                'nickname' => $membership->nickname,
                'introduction' => $membership->introduction,
                'tag' => $membership->member_tag,
                'picture' => $membership->user->profile?->pictureUrl(),
            ]),
        ]);
    }

    /** A message is from a leader, so the report goes to administrators. The copy survives its removal. */
    public function aboutMessage(GroupMessage $message, User $reporter, array $data): Report
    {
        return $this->file($message->group, $reporter, $data, [
            'subject_type' => 'message',
            'subject_user_id' => $message->author_id,
            'group_message_id' => $message->id,
            'admin_only' => true,
            'snapshot' => array_filter([
                'name' => $message->author?->name,
                'group' => $message->group->name,
                'subject' => $message->subject,
                'message' => $message->body,
            ]),
        ]);
    }

    public function aboutTopic(CommunityGroup $group, GroupTopic $topic, User $reporter, array $data): Report
    {
        return $this->aboutPost($group, $reporter, $data, $topic->author, [
            'subject_type' => 'topic',
            'group_topic_id' => $topic->id,
            'snapshot' => ['title' => $topic->title, 'text' => Polls::asText($topic)],
        ]);
    }

    /**
     * From a public page, by a visitor or a person outside the group. About the group, or about one of its events;
     * an administrator handles it.
     *
     * @param  array<string, mixed>  $data
     */
    public function fromPublicPage(CommunityGroup $group, ?Event $event, ?User $reporter, array $data): Report
    {
        return $this->file($group, $reporter, $data, [
            'subject_type' => $event === null ? 'group' : 'event',
            'event_id' => $event?->id,
            'admin_only' => true,
            'snapshot' => array_filter([
                'name' => $event === null ? $group->name : $event->title,
                'group' => $group->name,
                'description' => $event === null ? $group->description : $event->description,
            ]),
        ]);
    }

    /** A question from outside the group. Its sender is not a member, so administrators handle it. */
    public function aboutQuestion(GroupQuestion $question, User $reporter, array $data): Report
    {
        return $this->file($question->group, $reporter, $data, [
            'subject_type' => 'question',
            'subject_user_id' => $question->user_id,
            'group_question_id' => $question->id,
            'admin_only' => true,
            'snapshot' => array_filter(['name' => $question->user->name, 'group' => $question->group->name, 'text' => $question->body]),
        ]);
    }

    public function aboutReply(CommunityGroup $group, GroupReply $reply, User $reporter, array $data): Report
    {
        return $this->aboutPost($group, $reporter, $data, $reply->author, [
            'subject_type' => 'reply',
            'group_topic_id' => $reply->group_topic_id,
            'group_reply_id' => $reply->id,
            'snapshot' => ['title' => $reply->topic->title, 'text' => $reply->body],
        ]);
    }

    /** The photo stays on disk while a report holds it, so no copy is made. */
    public function aboutPhoto(CommunityGroup $group, GroupPhoto $photo, User $reporter, array $data): Report
    {
        return $this->aboutPost($group, $reporter, $data, $photo->author, [
            'subject_type' => 'photo',
            'group_photo_id' => $photo->id,
            'snapshot' => ['caption' => $photo->caption],
        ]);
    }

    /**
     * Feedback is read by those who run the event, and may have no name on it, so a report about it goes to
     * administrators, who are shown who wrote it.
     */
    public function aboutFeedback(CommunityGroup $group, Event $event, EventFeedback $feedback, User $reporter, array $data): Report
    {
        return $this->file($group, $reporter, $data, [
            'subject_type' => 'feedback',
            'subject_user_id' => $feedback->user_id,
            'event_id' => $event->id,
            'event_feedback_id' => $feedback->id,
            'admin_only' => true,
            'snapshot' => array_filter([
                'name' => $feedback->user?->name,
                'group' => $group->name,
                'title' => $event->title,
                'text' => trim(($feedback->rating === null ? '' : "{$feedback->rating}/5 ").$feedback->comment),
            ]),
        ]);
    }

    /** A post by a leader, or by someone no longer in the group, goes to administrators; a member's also to the leaders. */
    private function aboutPost(CommunityGroup $group, User $reporter, array $data, ?User $author, array $subject): Report
    {
        $membership = $author === null ? null : $group->membershipFor($author);

        return $this->file($group, $reporter, $data, [
            ...$subject,
            'subject_user_id' => $author?->id,
            'admin_only' => $membership === null || $membership->role !== 'member',
            'snapshot' => array_filter(['name' => $author?->name, 'group' => $group->name, ...$subject['snapshot']]),
        ]);
    }

    /**
     * A report about an event a leader made or hosts goes to administrators; one about an ordinary member's event is also
     * for the group's leaders.
     */
    public function aboutEvent(CommunityGroup $group, Event $event, User $reporter, array $data): Report
    {
        $maker = $event->created_by_user_id === null ? null : User::find($event->created_by_user_id);
        $runners = EventHosts::for($event)->where('status', 'accepted')->where('role', 'host')->pluck('user_id')->push($maker?->id);
        $leads = $group->activeMemberships()->whereIn('user_id', $runners->filter())->where('role', '!=', 'member')->exists();

        return $this->file($group, $reporter, $data, [
            'subject_type' => 'event',
            'subject_user_id' => $maker?->id,
            'event_id' => $event->id,
            // An event with nobody left to answer for it is the administrator's too.
            'admin_only' => $leads || $maker === null || $group->membershipFor($maker) === null,
            'snapshot' => array_filter([
                'name' => $event->title,
                'group' => $group->name,
                'when' => GroupEvents::when($event),
                'place' => $event->location_name_override,
                'address' => $event->address_override,
                'link' => $event->join_url,
                'description' => $event->description,
                'sign_up' => $event->settings?->signup_url,
                'made_by' => $maker?->name,
                'picture' => EventPictures::sources($event->settings)['src'] ?? null,
            ]),
        ]);
    }

    private function file(CommunityGroup $group, ?User $reporter, array $data, array $subject): Report
    {
        $urgent = in_array($data['category'], Report::SAFETY, true) || ($subject['subject_type'] === 'member' && $subject['admin_only']);

        $report = Report::create([
            ...$subject,
            'community_group_id' => $group->id,
            'reporter_id' => $reporter?->id,
            'reporter_email' => $reporter === null ? ($data['email'] ?? null) : null,
            'category' => $data['category'],
            'description' => $data['description'] ?? null,
            'wants_contact' => (bool) ($data['wants_contact'] ?? false),
            'urgent' => $urgent,
            'admin_only' => $subject['admin_only'] || $urgent,
        ]);

        // A flood of them from the open form would otherwise be a flood of mail.
        if ($reporter === null && Report::whereNull('reporter_id')->where('created_at', '>', now()->subHour())->count() > self::VISITOR_NOTICES_AN_HOUR) {
            return $report;
        }

        // The report is stored either way; a mail failure is logged and the daily list still carries it.
        foreach (User::role('administrator')->whereNotNull('email')->get() as $administrator) {
            try {
                $administrator->notify(new ReportReceived($report->id, $report->urgent, Report::categoryLabel($report->category), $group->name));
            } catch (\Throwable $e) {
                Log::error("Report notice failed for user {$administrator->id}: {$e->getMessage()}");
            }
        }

        return $report;
    }
}
