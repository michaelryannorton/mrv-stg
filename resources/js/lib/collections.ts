// The review layer shared by the staff screens of the curated collections (Outdoors, Art Galleries, Find Help, Lead a Group, Museums,
// Farmers Markets, Public Art).
// Shapes match App\Http\Controllers\Concerns\ReviewsCollection and App\Support\Collections.

export interface ReviewProps {
    key: string;
    label: string;
    canPublish: boolean;
    canExport: boolean;
    states: Record<string, string>;
    attentionOptions: Record<string, string>;
    attentionCounts: Record<string, number>;
    people: { id: number; name: string }[];
    notes: { count: number; text: string; names: string[] };
    me: number;
}

/** What each list row says about the review state. */
export interface ReviewRow {
    state: string;
    stateLabel: string;
    assignee: string | null;
    assigneeId: number | null;
    checkedBy: string | null;
}

/** What the edit screen knows of the record's review state. */
export interface ReviewRecord extends ReviewRow {
    version: string | null;
    unmet: string[];
    blockers: string[];
    /** Whether visitors see it, and what a Public record still needs (App\Support\Collections\Visibility). */
    visibility: string;
}

export interface HistoryLine {
    id: number;
    action: string;
    who: string;
    when: string;
    note: string | null;
    changes: { field: string; from: string; to: string }[];
    batch: string | null;
}

/** The choices that every list has in common (the rest are the collection's own). */
export interface ReviewChoices {
    attention: string;
    state: string;
}

export type ReviewAction = 'checked' | 'complete' | 'return' | 'publish' | 'hide' | 'take' | 'release' | 'assign';

/** Which actions the bar offers, in order, to a person who may publish or not. */
export function bulkActions(canPublish: boolean): { action: ReviewAction; label: string; needsNote?: boolean; needsPerson?: boolean }[] {
    const editor = [
        { action: 'checked' as const, label: 'Mark as checked today' },
        { action: 'complete' as const, label: 'Mark Complete (ready for review, not public)' },
        { action: 'take' as const, label: 'Assign to me' },
        { action: 'release' as const, label: 'Release' },
    ];
    const administrator = [
        { action: 'publish' as const, label: 'Make Public' },
        { action: 'return' as const, label: 'Return to the editor', needsNote: true },
        { action: 'hide' as const, label: 'Hide from the page' },
        { action: 'assign' as const, label: 'Assign to…', needsPerson: true },
    ];

    return canPublish ? [...editor, ...administrator] : editor;
}

export const ACTION_LABELS: Record<string, string> = {
    created: 'Added',
    updated: 'Saved',
    checked: 'Marked as checked',
    state: 'Changed state',
    assigned: 'Assignment',
    imported: 'Imported',
    bulk: 'Bulk change',
    file_update: 'Updated from a file',
    reminder_sent: 'Emailed a manager to check the details',
};

/**
 * The address of a staff list for some choices, leaving out what is not chosen and the list's usual "Show" choice.
 * Used by the lists of Museums, Farmers Markets and Public Art.
 */
export function choicesQuery(choices: object, page = 1, usualStatus = 'all'): Record<string, string> {
    const query: Record<string, string> = {};
    for (const [key, value] of Object.entries(choices) as [string, string][]) {
        if (value === '' || (key === 'status' && value === usualStatus)) continue;
        query[key] = value;
    }
    if (page > 1) query.page = String(page);

    return query;
}
