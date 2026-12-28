import { drawBar, INK, type Dated } from '@/lib/mrv/garden/charts';
import { type Garden } from '@/lib/mrv/garden/model';
import { dateWords } from '@/lib/mrv/garden/words';
import { slotDate } from '@/lib/mrv/town/days';
import { useEffect, useLayoutEffect, useRef, useState, type DependencyList, type PointerEvent } from 'react';

/** The date the page stands at, as a slot (lib/mrv/town/days.ts), and how to move it. */
export interface TheDate {
    date: number;
    onDate: (date: number) => void;
}
const settle = (d: number) => Math.max(0, Math.min(365, Math.round(d)));

/**
 * A drag across the drawing moves the date. A mouse moves it from the press on. A finger moves it once it goes sideways, or on a
 * tap, so that scrolling the page past a chart leaves the date alone.
 */
function useDrag(dated: React.RefObject<Dated | null>, onDate: (date: number) => void) {
    const press = useRef<{ x: number; y: number; on: boolean } | null>(null);
    const go = (e: PointerEvent<HTMLDivElement>) => {
        const svg = e.currentTarget.querySelector('svg');
        const d = dated.current;
        if (!svg || !d) return;
        const r = svg.getBoundingClientRect();
        const x = ((e.clientX - r.left) * svg.viewBox.baseVal.width) / r.width;
        onDate(settle(((x - d.from) / (d.to - d.from)) * 366 - 0.5));
    };

    return {
        onPointerDown: (e: PointerEvent<HTMLDivElement>) => {
            if (e.button !== 0) return;
            const mouse = e.pointerType === 'mouse';
            press.current = { x: e.clientX, y: e.clientY, on: mouse };
            e.currentTarget.setPointerCapture(e.pointerId);
            if (mouse) go(e);
        },
        onPointerMove: (e: PointerEvent<HTMLDivElement>) => {
            const p = press.current;
            if (!p) return;
            const [dx, dy] = [Math.abs(e.clientX - p.x), Math.abs(e.clientY - p.y)];
            if (!p.on && dx > 6 && dx > dy) p.on = true;
            if (p.on) go(e);
        },
        onPointerUp: (e: PointerEvent<HTMLDivElement>) => {
            const p = press.current;
            press.current = null;
            if (p && !p.on && Math.hypot(e.clientX - p.x, e.clientY - p.y) < 10) go(e);
        },
        onPointerCancel: () => {
            press.current = null;
        },
    };
}
/** Draws again when the width or `on` changes, and only moves the date otherwise. */
function useDated(draw: (host: HTMLElement) => Dated, on: DependencyList, date: number) {
    const host = useRef<HTMLDivElement>(null);
    const dated = useRef<Dated | null>(null);
    const [width, setWidth] = useState(0);
    useEffect(() => {
        const node = host.current;
        if (!node) return;
        const read = () => setWidth(node.clientWidth);
        read();
        const watch = new ResizeObserver(read);
        watch.observe(node);

        return () => watch.disconnect();
    }, []);
    useLayoutEffect(() => {
        if (host.current && width) dated.current = draw(host.current);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [width, ...on]);
    useLayoutEffect(() => {
        dated.current?.mark(date);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [date, width, ...on]);

    return [host, dated] as const;
}

/** A chart of the year with the page's date on it. Keys move the date in the bar at the top, which stays in view. */
export function DatedChart({ draw, on, id, date, onDate }: TheDate & { draw: (host: HTMLElement) => Dated; on: DependencyList; id: string }) {
    const [host, dated] = useDated(draw, on, date);

    return <div className="town-chart garden-drag" id={id} ref={host} {...useDrag(dated, onDate)} />;
}
/** A chart that marks the date but is not dragged. */
export function MarkedChart({
    draw,
    on,
    id,
    date,
}: {
    draw: (host: HTMLElement) => (date: number) => void;
    on: DependencyList;
    id: string;
    date: number;
}) {
    const [host] = useDated((node) => ({ mark: draw(node), from: 0, to: 1 }), on, date);

    return <div className="town-chart" id={id} ref={host} />;
}

/** The height of the site's own bar, which stays at the top of the window and is taller where its menu wraps. */
function useHeaderHeight() {
    useEffect(() => {
        const header = document.getElementById('site-header');
        if (!header) return;
        const root = document.documentElement.style;
        const read = () => root.setProperty('--garden-top', `${header.offsetHeight}px`);
        read();
        const watch = new ResizeObserver(read);
        watch.observe(header);

        return () => {
            watch.disconnect();
            root.removeProperty('--garden-top');
        };
    }, []);
}

/** The date for the whole page: it stays in view, and frost, sowing and water answer for it. */
export function DateBar({ g, today, date, onDate }: TheDate & { g: Garden; today: number }) {
    useHeaderHeight();
    const [host, dated] = useDated((node) => drawBar(node, g), [g], date);
    const words = dateWords(g, date);
    const keys = (e: React.KeyboardEvent) => {
        const by = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1, PageDown: -30, PageUp: 30 }[e.key];
        if (by) onDate((date + by + 366) % 366);
        else if (e.key === 'Home') onDate(0);
        else if (e.key === 'End') onDate(365);
        else return;
        e.preventDefault();
    };

    return (
        <div className="garden-when">
            <div className="mrv-container">
                <div className="garden-whenline">
                    <b>{slotDate(date)}</b>
                    <span>{words}</span>
                    {date !== today && (
                        <button
                            type="button"
                            className="town-button"
                            onClick={() => {
                                onDate(today);
                                host.current?.focus();
                            }}
                        >
                            Today
                        </button>
                    )}
                </div>
                <div
                    className="town-chart garden-bar garden-drag"
                    ref={host}
                    role="slider"
                    tabIndex={0}
                    aria-label="Date"
                    aria-valuemin={0}
                    aria-valuemax={365}
                    aria-valuenow={date}
                    aria-valuetext={`${slotDate(date)}. ${words}`}
                    onKeyDown={keys}
                    {...useDrag(dated, onDate)}
                />
            </div>
        </div>
    );
}

export const Night = ({ hard = false }: { hard?: boolean }) => <i className="garden-night" style={{ background: hard ? INK.hard : INK.frost }} />;
