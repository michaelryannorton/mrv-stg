<?php

namespace App\Support\Collections;

/**
 * What an import adds to a record it creates. The record starts In progress and not shown whatever the research file says (decision 2026-12-24);
 * the file's own answer is kept in `research_shown`, and the values written are kept in `import_snapshot` so a later update from a file can tell
 * a field an editor has changed from one nobody touched.
 */
final class ImportedRecord
{
    /** Fields left out of the snapshot: identity and review bookkeeping, which an update from a file never rewrites. */
    private const NOT_SNAPSHOT = ['source_id', 'slug', 'is_hidden', 'review_state', 'research_shown', 'import_snapshot', 'parent_id'];

    /**
     * @param  array<string, mixed>  $record  the columns the import is about to write
     * @return array<string, mixed>
     */
    public static function stamp(array $record, bool $researchShown): array
    {
        $snapshot = array_diff_key($record, array_flip(self::NOT_SNAPSHOT));

        return [
            ...$record,
            'is_hidden' => true,
            'review_state' => 'in_progress',
            'research_shown' => $researchShown,
            'import_snapshot' => $snapshot,
        ];
    }
}
