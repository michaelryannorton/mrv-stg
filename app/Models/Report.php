<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a person reported: a group, a member of one, an event, a message a leader sent, or a post in a conversation. */
class Report extends Model
{
    public const CATEGORIES = [
        'safety_threat', 'child_safety', 'harassment', 'spam', 'impersonation', 'wrong_information', 'photo_of_me', 'other',
    ];

    /** These go to administrators only and are marked urgent. */
    public const SAFETY = ['safety_threat', 'child_safety'];

    public const STATUSES = ['open', 'under_review', 'actioned', 'dismissed', 'closed'];

    /** Still waiting on someone. */
    public const WAITING = ['open', 'under_review'];

    protected $fillable = [
        'community_group_id', 'reporter_id', 'reporter_email', 'subject_type', 'subject_user_id', 'group_message_id', 'event_id', 'group_topic_id', 'group_reply_id', 'group_photo_id', 'event_feedback_id', 'group_question_id', 'category', 'description',
        'wants_contact', 'snapshot', 'urgent', 'admin_only', 'status', 'resolved_at',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'wants_contact' => 'boolean',
        'urgent' => 'boolean',
        'admin_only' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    protected $attributes = ['status' => 'open'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(GroupMessage::class, 'group_message_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(GroupTopic::class, 'group_topic_id');
    }

    public function reply(): BelongsTo
    {
        return $this->belongsTo(GroupReply::class, 'group_reply_id');
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(GroupPhoto::class, 'group_photo_id');
    }

    /** The event reported, whoever may or may not see it now. */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withoutGlobalScope(Event::PUBLIC_ONLY);
    }

    public function history(): HasMany
    {
        return $this->hasMany(ModerationLog::class);
    }

    public function moveTo(string $status, ?User $actor, ?string $note = null): void
    {
        $this->update(['status' => $status, 'resolved_at' => in_array($status, self::WAITING, true) ? null : now()]);
        ModerationLog::record('report_status', $this->group, $actor, $this->subject_user_id,
            trim(self::statusLabel($status, 'en').($note ? ". {$note}" : '')), $this->id);
    }

    public static function categoryLabel(string $category): string
    {
        return __("groups.category.{$category}");
    }

    public static function statusLabel(string $status, ?string $locale = null): string
    {
        return __("groups.report_status.{$status}", [], $locale);
    }

    /** @return array<string, string> */
    public static function categoryLabels(): array
    {
        return array_combine(self::CATEGORIES, array_map(self::categoryLabel(...), self::CATEGORIES));
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return array_combine(self::STATUSES, array_map(fn (string $status) => self::statusLabel($status), self::STATUSES));
    }

    /** What the person was told and what the record shows, in one line. */
    public function about(): string
    {
        $key = in_array($this->subject_type, ['member', 'message', 'event', 'topic', 'reply', 'photo', 'feedback', 'question'], true) ? $this->subject_type : 'group';

        return __("groups.about.{$key}",
            ['name' => $this->snapshot['name'] ?? __('groups.about.unknown')]);
    }
}
