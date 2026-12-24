import { Panel } from '@/components/layout/panel';
import { ACTION_LABELS, type HistoryLine } from '@/lib/collections';

/** The last changes made to a record: who, when, and the fields that changed. Changes to private notes are shown only to people who may read them. */
export function HistoryPanel({ history }: { history: HistoryLine[] }) {
    return (
        <Panel title="History" description="The last 50 changes to this record.">
            {history.length === 0 ? (
                <p className="text-muted-foreground text-sm">Nothing has been recorded for this record yet.</p>
            ) : (
                <ol className="flex flex-col gap-3 text-sm">
                    {history.map((line) => (
                        <li key={line.id} className="flex flex-col gap-1">
                            <span>
                                <strong>{ACTION_LABELS[line.action] ?? line.action}</strong> by {line.who}, {line.when} PST
                                {line.batch ? ' (as part of a bulk change)' : ''}
                            </span>
                            {line.note && <span className="text-muted-foreground">Note: {line.note}</span>}
                            {line.changes.length > 0 && (
                                <details>
                                    <summary className="cursor-pointer underline underline-offset-4">
                                        {line.changes.length} {line.changes.length === 1 ? 'field' : 'fields'} changed
                                    </summary>
                                    <ul className="mt-1 flex flex-col gap-1 pl-5">
                                        {line.changes.map((c) => (
                                            <li key={c.field} className="break-words">
                                                <code>{c.field}</code>: {c.from} → {c.to}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </Panel>
    );
}
