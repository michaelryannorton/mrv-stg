import { selectClass } from '@/components/arts/shared';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { type ReviewAction, type ReviewProps, type ReviewRecord } from '@/lib/collections';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Where a record is in its review: In progress, Complete (waiting for an administrator, not public), Returned, Public or Hidden.
 * An editor can mark it Complete; only an administrator can make it Public or return it.
 */
export function ReviewPanel({ review, record, routeName }: { review: ReviewProps; record: ReviewRecord & { id: number }; routeName: string }) {
    const [note, setNote] = useState('');
    const [person, setPerson] = useState('');
    const act = (action: ReviewAction, extra: Record<string, unknown> = {}) =>
        router.post(route(routeName, record.id), { action, note, ...extra }, { preserveScroll: true, onSuccess: () => setNote('') });
    const mine = record.assigneeId === review.me;
    const complete = record.state === 'complete';

    return (
        <Panel title="Review" tone={complete ? 'attention' : 'plain'}>
            <div className="flex flex-col gap-3 text-sm">
                <p className="flex flex-wrap items-center gap-2">
                    <Badge variant={record.state === 'public' ? 'default' : 'secondary'}>{record.stateLabel}</Badge>
                    {record.state === 'public' && <span>Visitors can see it.</span>}
                    {record.state !== 'public' && <span>Visitors cannot see it.</span>}
                    {record.assignee ? <span>Assigned to {record.assignee}.</span> : <span>Not assigned.</span>}
                    {record.checkedBy && <span>Last checked by {record.checkedBy}.</span>}
                </p>

                {record.unmet.length > 0 && record.state !== 'public' && (
                    <div>
                        <p className="font-medium">Before it can be marked Complete:</p>
                        <ul className="list-disc pl-5">
                            {record.unmet.map((u) => (
                                <li key={u}>{u}</li>
                            ))}
                        </ul>
                    </div>
                )}
                {record.blockers.length > 0 && <p className="font-medium">It cannot be made Public: {record.blockers.join(' ')}</p>}

                <div className="grid gap-2">
                    <Label htmlFor="review-note">Note {review.canPublish ? '(required when returning)' : 'to the reviewer (optional)'}</Label>
                    <Textarea id="review-note" rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
                </div>

                <div className="flex flex-wrap gap-2">
                    {record.state !== 'complete' && record.state !== 'public' && (
                        <Button type="button" size="sm" disabled={record.unmet.length > 0} onClick={() => act('complete')}>
                            Mark Complete (not public yet)
                        </Button>
                    )}
                    <Button type="button" size="sm" variant="outline" onClick={() => act('checked')}>
                        Mark as checked today
                    </Button>
                    {mine ? (
                        <Button type="button" size="sm" variant="outline" onClick={() => act('release')}>
                            Release this record
                        </Button>
                    ) : (
                        <Button type="button" size="sm" variant="outline" onClick={() => act('take')}>
                            Take this record
                        </Button>
                    )}
                    {review.canPublish && record.state !== 'public' && (
                        <Button type="button" size="sm" disabled={record.blockers.length > 0} onClick={() => act('publish')}>
                            Make Public
                        </Button>
                    )}
                    {review.canPublish && complete && (
                        <Button type="button" size="sm" variant="outline" disabled={note.trim() === ''} onClick={() => act('return')}>
                            Return to the editor
                        </Button>
                    )}
                    {review.canPublish && record.state === 'public' && (
                        <Button type="button" size="sm" variant="outline" onClick={() => act('hide')}>
                            Hide from the page
                        </Button>
                    )}
                </div>

                {review.canPublish && (
                    <div className="flex flex-wrap items-end gap-2">
                        <div className="grid gap-2">
                            <Label htmlFor="review-person">Assign to</Label>
                            <select id="review-person" className={selectClass} value={person} onChange={(e) => setPerson(e.target.value)}>
                                <option value="">Choose…</option>
                                {review.people.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={person === ''}
                            onClick={() => act('assign', { assignee_id: person })}
                        >
                            Assign
                        </Button>
                    </div>
                )}
            </div>
        </Panel>
    );
}
