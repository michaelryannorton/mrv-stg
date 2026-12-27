<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A topic or reply that the site holds for review: it is shown to its author as if it were up, and to no one else, until
 * a reviewer approves it. Read and written only through App\Support\Safety\ContentHolds.
 */
class ContentHold extends Model
{
    protected $guarded = [];

    protected $casts = ['rules' => 'array', 'notified_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** The writer changed the text to one that is not held, so there is nothing left to decide. */
    public const REPLACED = 'replaced';

    /** What each kind of held item is called on the screens. The keys are also the names of the settings in contact.surfaces. */
    public const KINDS = [
        'topic' => 'A topic',
        'reply' => 'A reply',
        'photo' => 'A photo caption',
        'question' => 'A question to the organizers',
        'feedback' => 'Event feedback',
        'request' => 'A request to join',
        'bio' => 'A profile introduction',
        'intro' => 'An introduction in a group',
    ];

    /** Kinds whose text is a field of something else and is written to it only when a reviewer approves. */
    public const FIELDS = ['bio', 'intro'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The held row, whoever may see it; null for the kinds that are a field (see FIELDS). */
    public function item(): ?Model
    {
        $class = match ($this->kind) {
            'topic' => GroupTopic::class,
            'reply' => GroupReply::class,
            'photo' => GroupPhoto::class,
            'question' => GroupQuestion::class,
            'feedback' => EventFeedback::class,
            'request' => GroupApplication::class,
            default => null,
        };

        return $class === null ? null : $class::withoutGlobalScopes()->find($this->item_id);
    }
}
