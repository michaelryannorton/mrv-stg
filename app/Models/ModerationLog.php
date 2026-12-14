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
        'removed' => 'Removed from the group',
        'banned' => 'Banned from the group',
        'unbanned' => 'Lifted a ban',
        'left' => 'Left the group',
        'offered' => 'Offered ownership',
        'offer_withdrawn' => 'Withdrew the ownership offer',
        'offer_accepted' => 'Accepted ownership',
        'offer_declined' => 'Declined ownership',
        'report_status' => 'Changed a report',
        'group_archived' => 'Archived the group',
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
        'topic_pinned' => 'Pinned a topic',
        'topic_unpinned' => 'Unpinned a topic',
        'topic_closed' => 'Closed a topic',
        'topic_reopened' => 'Reopened a topic',
        'topic_removed' => 'Removed a topic',
        'reply_removed' => 'Removed a reply',
    ];

    protected $fillable = ['community_group_id', 'actor_id', 'target_user_id', 'report_id', 'action', 'note'];

    public static function record(string $action, ?CommunityGroup $group, ?User $actor, ?int $targetUserId = null, ?string $note = null, ?int $reportId = null): void
    {
        self::create([
            'action' => $action,
            'community_group_id' => $group?->id,
            'actor_id' => $actor?->id,
            'target_user_id' => $targetUserId,
            'note' => $note,
            'report_id' => $reportId,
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
}
