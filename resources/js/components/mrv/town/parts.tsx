import { hideTip, setTip } from '@/lib/mrv/town/svg';
import { useEffect, useRef, useState, type DependencyList, type ReactNode } from 'react';

/** The box that follows the pointer; one for the page. */
export const Tip = () => <div className="town-tip" ref={setTip} hidden />;

/**
 * A box for one of the charts in lib/mrv/town/charts.ts. The chart is drawn again when its width or anything in `on` changes.
 * With a `label` the box can be reached by key, for charts that answer to the arrow keys.
 */
export function Drawing({ draw, on, label, id }: { draw: (host: HTMLDivElement) => void; on: DependencyList; label?: string; id?: string }) {
    const host = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const node = host.current;
        if (!node) return;
        setWidth(node.clientWidth);
        const watch = new ResizeObserver(() => setWidth(node.clientWidth));
        watch.observe(node);

        return () => watch.disconnect();
    }, []);
    useEffect(() => {
        if (!host.current || !width) return;
        hideTip();
        draw(host.current);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [width, ...on]);

    return <div className="town-chart" id={id} ref={host} {...(label ? { tabIndex: 0, role: 'group', 'aria-label': label } : {})} />;
}

/** A sentence with its first part in bold: the text between two pairs of asterisks. */
export function Words({ children, className = 'town-say', live = false }: { children: string; className?: string; live?: boolean }) {
    return (
        <p className={className} aria-live={live ? 'polite' : undefined}>
            {children.split('**').map((part, i) => (i % 2 ? <b key={i}>{part}</b> : part))}
        </p>
    );
}

export function Key({ color, line = false, children }: { color: string; line?: boolean; children: ReactNode }) {
    return (
        <span>
            <i className={line ? 'line' : undefined} style={{ background: color }} />
            {children}
        </span>
    );
}
export function Ramp({ colors, from, to, width }: { colors: readonly string[]; from: string; to: string; width?: number }) {
    return (
        <span>
            {from}
            <span className="ramp" style={{ background: `linear-gradient(90deg,${colors.join(',')})`, width }} />
            {to}
        </span>
    );
}

export function DataTable({ heads, rows }: { heads: string[]; rows: Array<Array<string | number>> }) {
    return (
        <div className="town-table">
            <table>
                <thead>
                    <tr>
                        {heads.map((h) => (
                            <th key={h} scope="col">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, n) => (
                        <tr key={n}>
                            {r.map((c, k) =>
                                k ? (
                                    <td key={k}>{c}</td>
                                ) : (
                                    <th key={k} scope="row">
                                        {c}
                                    </th>
                                ),
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
/** The numbers behind a chart, folded away; they are worked out when they are asked for. */
export function Numbers({ table }: { table: () => { heads: string[]; rows: Array<Array<string | number>> } }) {
    const [open, setOpen] = useState(false);

    return (
        <details className="town-numbers" onToggle={(e) => setOpen(e.currentTarget.open)}>
            <summary>Show the numbers</summary>
            {open && <DataTable {...table()} />}
        </details>
    );
}
