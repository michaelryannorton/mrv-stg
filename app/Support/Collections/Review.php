<?php

namespace App\Support\Collections;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Every change of a record's review state, in one place (decisions/2026-12-24-review-workflow-collection-access-private-notes-and-admin-only-export.md).
 * Complete is the editor's mark that a record looks ready; it never publishes. Only a person who holds the collection's publish permission makes
 * a record Public. `is_hidden` is set from the state so the public pages, which read it, need no change.
 */
final class Review
{
    public const ACTIONS = ['checked', 'complete', 'return', 'publish', 'hide', 'take', 'release', 'assign'];

    /** Actions that need the collection's publish permission. */
    private const PUBLISHER_ONLY = ['return', 'publish', 'hide', 'assign'];

    /**
     * What stops this person doing this to this record, or null when it is allowed. The reason is written for the person.
     */
    public static function refusal(Model $record, string $action, User $by, ?User $assignee = null): ?string
    {
        $key = Collections::forModel($record)->key;
        if (! CollectionAccess::canEdit($by, $key)) {
            return 'You do not have access to this collection.';
        }
        if (in_array($action, self::PUBLISHER_ONLY, true) && ! CollectionAccess::canPublish($by, $key)) {
            return 'Only an administrator can do this.';
        }

        return match ($action) {
            'complete' => self::completeRefusal($record),
            'publish' => self::publishRefusal($record),
            'return' => $record->review_state !== 'complete' ? 'Only a record marked Complete can be returned.' : null,
            'assign' => $assignee === null || ! CollectionAccess::canEdit($assignee, $key) ? 'Choose someone who has access to this collection.' : null,
            'take' => $record->assigned_to !== null && $record->assigned_to !== $by->id && ! CollectionAccess::canPublish($by, $key) ? 'Someone else has this record. An administrator can reassign it.' : null,
            default => null,
        };
    }

    /**
     * Do an action. Returns null on success, or the reason it was refused. Writes the history line.
     */
    public static function apply(Model $record, string $action, User $by, ?string $note = null, ?string $batch = null, ?User $assignee = null): ?string
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException("Unknown review action {$action}");
        }
        if ($reason = self::refusal($record, $action, $by, $assignee)) {
            return $reason;
        }
        if ($action === 'return' && trim((string) $note) === '') {
            return 'Say what needs to change before returning a record.';
        }

        $before = $record->review_state;
        $today = now('America/Los_Angeles')->toDateString();
        $values = match ($action) {
            'checked' => ['checked_on' => $today, 'checked_by' => $by->id],
            'complete' => ['review_state' => 'complete', 'is_hidden' => true],
            'return' => ['review_state' => 'returned', 'is_hidden' => true],
            'publish' => ['review_state' => 'public', 'is_hidden' => false, 'published_at' => now(), 'published_by' => $by->id],
            'hide' => ['review_state' => 'hidden', 'is_hidden' => true],
            'take' => ['assigned_to' => $by->id, 'assigned_at' => now()],
            'release' => ['assigned_to' => null, 'assigned_at' => null],
            'assign' => ['assigned_to' => $assignee?->id, 'assigned_at' => now()],
        };
        if ($action === 'complete' && $before === 'public') {
            // A Public record stays Public; this is only a mark that the editor looked again.
            $values = ['checked_on' => $today, 'checked_by' => $by->id];
        }
        // A hold on a record or on a provider stays hidden whatever state it is in.
        if (($values['is_hidden'] ?? true) === false && ($stop = self::publishRefusal($record))) {
            return $stop;
        }
        $values['updated_by'] = $by->id;

        $changes = Revisions::diff($record->getAttributes(), $values);
        $record->fill($values)->save();
        $revisionAction = in_array($action, ['complete', 'return', 'publish', 'hide'], true) ? 'state' : ($action === 'checked' ? 'checked' : 'assigned');
        Revisions::record($record, $revisionAction, $by, $changes, $note ?: ucfirst($action), $batch);

        return null;
    }

    /** A new batch id for a bulk action. */
    public static function batch(): string
    {
        return (string) Str::uuid();
    }

    private static function completeRefusal(Model $record): ?string
    {
        if ($record->review_state === 'complete') {
            return 'This record is already marked Complete.';
        }
        $unmet = Collections::forModel($record)->unmet($record);

        return $unmet === [] ? null : 'Not ready: '.implode(' ', $unmet);
    }

    private static function publishRefusal(Model $record): ?string
    {
        $collection = Collections::forModel($record);
        $stops = $collection->blockers($record);
        // A record that is Public already is not asked again; the rule is for what is about to go on the pages.
        if ($record->review_state !== 'public') {
            $stops = [...$stops, ...$collection->publishNeeds($record)];
        }

        return $stops === [] ? null : implode(' ', $stops);
    }
}
