import { CHECKLISTS, progress, readTicks, storageKey, toggled, type ToolId } from '@/lib/lead-a-group';
import { useEffect, useState } from 'react';

/**
 * A checklist whose ticks live in this browser only (localStorage). Nothing is sent to the site, no score is made and
 * nobody else can see it. The ticks are read after the page loads, so the server and the first draw agree.
 */
export function Checklist({ tool }: { tool: ToolId }) {
    const list = CHECKLISTS[tool];
    const [ticks, setTicks] = useState<string[]>([]);

    useEffect(() => {
        const found = readTicks(tool, typeof window === 'undefined' ? null : window.localStorage);
        if (found.length) setTicks(found);
    }, [tool]);

    const save = (next: string[]) => {
        setTicks(next);
        try {
            window.localStorage.setItem(storageKey(tool), JSON.stringify(next));
        } catch {
            // Storage can be switched off; the ticks then last until the page closes.
        }
    };

    const { done, total } = progress(tool, ticks);

    return (
        <section className="card lead-check" aria-labelledby={`check-${tool}`}>
            <h2 id={`check-${tool}`}>{list.title}</h2>
            <p className="card-note">{list.intro}</p>
            {list.groups.map((group) => (
                <fieldset key={group.title}>
                    <legend>{group.title}</legend>
                    <ul>
                        {group.items.map((item) => (
                            <li key={item.id}>
                                <label>
                                    <input type="checkbox" checked={ticks.includes(item.id)} onChange={() => save(toggled(ticks, item.id))} />
                                    <span>{item.text}</span>
                                </label>
                            </li>
                        ))}
                    </ul>
                </fieldset>
            ))}
            <p className="card-note" role="status">
                {done} of {total} ticked.
            </p>
            <div className="lead-check-actions">
                <button type="button" className="btn-toggle" onClick={() => window.print()}>
                    Print this list
                </button>
                <button type="button" className="btn-toggle" onClick={() => save([])} disabled={done === 0}>
                    Clear the ticks
                </button>
            </div>
        </section>
    );
}
