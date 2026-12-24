<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Support\Collections\Collections;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record in a curated collection that goes through review: In progress, Complete, Returned, Public (or Hidden after being Public).
 * `is_hidden` mirrors "not Public" so the public pages keep reading it; only App\Support\Collections\Review changes the state.
 *
 * @property string $review_state
 */
trait ReviewedRecord
{
    public const STATES = [
        'in_progress' => 'In progress',
        'complete' => 'Complete, awaiting review',
        'returned' => 'Returned to the editor',
        'public' => 'Public',
        'hidden' => 'Hidden',
    ];

    /**
     * `is_hidden` always follows the state (a record is shown only when it is Public). Code that still sets `is_hidden` alone (an import, an older
     * test) is read as a change of state: shown means Public, hidden means not Public.
     */
    protected static function bootReviewedRecord(): void
    {
        static::saving(function ($record) {
            $state = $record->review_state ?? 'in_progress';
            if ($record->isDirty('is_hidden') && ! $record->isDirty('review_state')) {
                $state = $record->is_hidden ? ($state === 'public' ? 'hidden' : $state) : 'public';
            }
            // A record that may never be shown (a place on hold, a provider on hold or closed) is taken off the page whatever else is saved.
            if ($state === 'public' && Collections::forModel($record)->blockers($record) !== []) {
                $state = 'hidden';
            }
            if ($state === 'public' && $record->published_at === null) {
                $record->published_at = now();
            }
            $record->review_state = $state;
            $record->is_hidden = $state !== 'public';
        });
    }

    public function initializeReviewedRecord(): void
    {
        $this->mergeFillable(['review_state', 'published_at', 'published_by', 'assigned_to', 'assigned_at', 'checked_by', 'import_snapshot', 'research_shown']);
        $this->mergeCasts(['published_at' => 'datetime', 'assigned_at' => 'datetime', 'import_snapshot' => 'array', 'research_shown' => 'boolean']);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function collectionKey(): string
    {
        return Collections::forModel($this)->key;
    }

    public function isPublic(): bool
    {
        return $this->review_state === 'public';
    }

    /** The name shown in lists and in the history (the title of a guide, the name of anything else). */
    public function recordTitle(): string
    {
        return (string) ($this->name ?? $this->title ?? "#{$this->getKey()}");
    }
}
