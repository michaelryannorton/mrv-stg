<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who did what to whom in a group. Entries are added and never changed. */
class ModerationLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'moderation_log';

    public const LABELS = [
        'role' => 'Changed a role',
        'admission_changed' => 'Changed how people join the group',
        'application_approved' => 'Approved a request to join',
        'application_declined' => 'Did not approve a request to join',
        'application_record_read' => 'An administrator read the answers to a request to join',
        'removed' => 'Removed from the group',
        'banned' => 'Banned from the group',
        'blocked' => 'Blocked a person outside the group',
        'unbanned' => 'Lifted a ban',
        'left' => 'Left the group',
        'offered' => 'Offered ownership',
        'offer_withdrawn' => 'Withdrew the ownership offer',
        'offer_accepted' => 'Accepted ownership',
        'offer_declined' => 'Declined ownership',
        'report_status' => 'Changed a report',
        'group_archived' => 'Archived the group',
        'invitations_bulk' => 'Invited several people at once by email',
        'event_published' => 'An event was published on the day set for it',
        'event_guest_added' => 'Added a guest to an event',
        'event_guest_removed' => 'Removed an added guest from an event',
        'group_closing_set' => 'Set a day for the group to close',
        'group_closing_cancelled' => 'Kept the group open',
        'group_closed' => 'The group closed on its day',
        'title_set' => 'Set a leadership title',
        'profile_cleared' => 'Removed a profile picture and description',
        'event_scheduled' => 'Scheduled an event',
        'event_changed' => 'Changed an event',
        'event_cancelled' => 'Cancelled an event',
        'event_restored' => 'Restored an event',
        'event_deleted' => 'Deleted a draft event',
        'rsvp_removed' => 'Took a person off an event list',
        'rsvp_approved' => 'Approved a person for an event',
        'rsvp_refused' => 'Did not approve a person for an event',
        'event_invited' => 'Invited members to an event',
        'invite_removed' => 'Took back an event invitation',
        'event_postponed' => 'Postponed an event',
        'template_saved' => 'Saved an event template',
        'template_removed' => 'Removed an event template',
        'series_ended' => 'Ended a repeating event',
        'host_asked' => 'Asked a person to host an event',
        'helper_added' => 'Named a check-in helper',
        'host_removed' => 'Took a person off hosting or helping',
        'picture_removed' => 'Removed an event picture',
        'message_sent' => 'Sent a message',
        'message_removed' => 'Removed a message',
        'message_scheduled' => 'Scheduled a message',
        'message_cancelled' => 'Cancelled a scheduled message',
        'message_resumed' => 'Put a cancelled message back to wait for a new time',
        'topic_pinned' => 'Pinned a topic',
        'everyone_mentioned' => 'Wrote to everyone in a conversation',
        'message_pinned' => 'Pinned an announcement',
        'message_unpinned' => 'Unpinned an announcement',
        'event_pinned' => 'Pinned an event',
        'event_unpinned' => 'Unpinned an event',
        'topic_scheduled' => 'Scheduled a topic',
        'topic_schedule_removed' => 'Took back a scheduled topic',
        'follow_up_sent' => 'Sent a follow-up to those who came',
        'topic_unpinned' => 'Unpinned a topic',
        'topic_closed' => 'Closed a topic',
        'topic_reopened' => 'Reopened a topic',
        'poll_ended' => 'Ended a poll',
        'poll_reopened' => 'Reopened a poll',
        'topic_removed' => 'Removed a topic',
        'reply_removed' => 'Removed a reply',
        'photo_removed' => 'Removed a photo',
        'photo_erased' => 'Deleted the picture of a removed photo',
        'attendance_deleted' => 'Deleted attendance notes',
        'file_removed' => 'Removed a file',
        'guide_removed' => 'Removed a guide',
        'post_approved' => 'Approved a post',
        'post_refused' => 'Did not approve a post',
        'posting_paused' => 'Paused a person’s posting',
        'posting_resumed' => 'Lifted a pause on posting',
        'group_joins_paused' => 'Paused new members',
        'group_joins_resumed' => 'Took new members again',
        'group_posting_paused' => 'Paused posting in the group',
        'group_posting_resumed' => 'Allowed posting again',
        'group_messages_paused' => 'Paused announcements and event messages',
        'group_messages_resumed' => 'Allowed announcements and event messages again',
        'permission_granted' => 'Gave a person a permission',
        'permission_revoked' => 'Took a permission back',
        'account_suspended' => 'Suspended an account',
        'account_restored' => 'Lifted a suspension',
        'posting_rules_changed' => 'Changed the posting rules',
        'appeal_upheld' => 'Kept a decision after an appeal',
        'appeal_overturned' => 'Undid a decision after an appeal',
    ];

    protected $fillable = ['community_group_id', 'actor_id', 'target_user_id', 'report_id', 'action', 'note', 'group_topic_id', 'group_reply_id', 'group_photo_id'];

    public static function record(string $action, ?CommunityGroup $group, ?User $actor, ?int $targetUserId = null, ?string $note = null, ?int $reportId = null, ?int $topicId = null, ?int $replyId = null, ?int $photoId = null): void
    {
        self::create([
            'action' => $action,
            'community_group_id' => $group?->id,
            'actor_id' => $actor?->id,
            'target_user_id' => $targetUserId,
            'note' => $note,
            'report_id' => $reportId,
            'group_topic_id' => $topicId,
            'group_reply_id' => $replyId,
            'group_photo_id' => $photoId,
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }
}
