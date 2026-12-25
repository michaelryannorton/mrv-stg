<?php

namespace App\Support\Collections;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A Public record needs a picture that is ticked, Cleared and not expired (decisions/2026-12-24-review-workflow-...md, update of
 * 2026-12-24 15:32). When a person's action, or a date passing, leaves a Public record without one, it is returned to an editor
 * in the same step and the history says why.
 */
final class PictureWatch
{
    public const NOTE = 'Taken off the page: no approved picture';

    /** True when the record is Public and the rule applies and nothing satisfies it. */
    public static function failing(Model $record): bool
    {
        return $record->review_state === 'public'
            && method_exists($record, 'lacksPicture')
            && $record->lacksPicture();
    }

    /**
     * Returns the record to an editor when it is Public and has no shown picture. Returns what to add to a message for the
     * person who acted ('' when nothing changed). `$by` is null when a command does it.
     */
    public static function settle(?Model $record, ?User $by, ?string $batch = null, bool $write = true): string
    {
        if ($record === null) {
            return '';
        }
        $record->unsetRelations();
        if (! self::failing($record)) {
            return '';
        }
        if ($write) {
            $values = ['review_state' => 'returned', 'is_hidden' => true];
            if ($by !== null) {
                $values['updated_by'] = $by->id;
            }
            $changes = Revisions::diff($record->getAttributes(), $values);
            $record->forceFill($values)->save();
            Revisions::record($record, 'state', $by, $changes, self::NOTE, $batch);
        }

        return ' The record has no approved picture left, so it was taken off the page and returned to an editor.';
    }
}
