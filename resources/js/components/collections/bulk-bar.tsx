import { selectClass } from '@/components/arts/shared';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { bulkActions, type ReviewAction, type ReviewProps } from '@/lib/collections';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * The bar above a list: select the rows on the page or everything the filter matches, then do one action to them.
 * The server runs the filter again and applies at most 1,000 records in one step.
 */
export function BulkBar({
    review,
    routeName,
    ids,
    selected,
    onSelect,
    total,
    filters,
}: {
    review: ReviewProps;
    routeName: string;
    ids: number[];
    selected: number[];
    onSelect: (ids: number[]) => void;
    total: number;
    filters: Record<string, string>;
}) {
    const [action, setAction] = useState<ReviewAction | ''>('');
    const [note, setNote] = useState('');
    const [person, setPerson] = useState('');
    const [allMatching, setAllMatching] = useState(false);
    const actions = bulkActions(review.canPublish);
    const chosen = actions.find((a) => a.action === action);
    const count = allMatching ? total : selected.length;
    const allOnPage = ids.length > 0 && ids.every((id) => selected.includes(id));

    const run = () => {
        if (!chosen || count === 0) return;
        router.post(
            route(routeName),
            {
                action: chosen.action,
                note,
                assignee_id: person,
                ...(allMatching ? { all: true, filters } : { ids: selected }),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    onSelect([]);
                    setAllMatching(false);
                    setNote('');
                },
            },
        );
    };

    return (
        <div
            className="bg-tools border-border mb-3 flex flex-col gap-3 rounded-xl border p-3 text-sm"
            role="group"
            aria-label="Actions on several records"
        >
            <div className="flex flex-wrap items-center gap-3">
                <label className="inline-flex min-h-6 items-center gap-2">
                    <input
                        type="checkbox"
                        checked={allOnPage}
                        onChange={(e) => {
                            onSelect(e.target.checked ? ids : []);
                            setAllMatching(false);
                        }}
                    />
                    Select the {ids.length} on this page
                </label>
                {allOnPage && total > ids.length && (
                    <label className="inline-flex min-h-6 items-center gap-2">
                        <input type="checkbox" checked={allMatching} onChange={(e) => setAllMatching(e.target.checked)} />
                        Select all {total} that match the filters
                    </label>
                )}
                <span className="text-muted-foreground">{count === 0 ? 'Nothing selected.' : `${count} selected.`}</span>
            </div>
            {count > 0 && (
                <div className="flex flex-wrap items-end gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="bulk-action">Do this to them</Label>
                        <select
                            id="bulk-action"
                            className={selectClass}
                            value={action}
                            onChange={(e) => setAction(e.target.value as ReviewAction | '')}
                        >
                            <option value="">Choose…</option>
                            {actions.map((a) => (
                                <option key={a.action} value={a.action}>
                                    {a.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    {chosen?.needsPerson && (
                        <div className="grid gap-2">
                            <Label htmlFor="bulk-person">Person</Label>
                            <select id="bulk-person" className={selectClass} value={person} onChange={(e) => setPerson(e.target.value)}>
                                <option value="">Choose…</option>
                                {review.people.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    {(chosen?.needsNote || chosen?.action === 'complete') && (
                        <div className="grid min-w-64 flex-1 gap-2">
                            <Label htmlFor="bulk-note">
                                {chosen.needsNote ? 'What needs to change (required)' : 'Note to the reviewer (optional)'}
                            </Label>
                            <Textarea id="bulk-note" rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
                        </div>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        disabled={!chosen || (chosen.needsNote && note.trim() === '') || (chosen.needsPerson && person === '')}
                        onClick={run}
                    >
                        Do it for {count}
                    </Button>
                </div>
            )}
        </div>
    );
}
