import { classes } from '@/lib/mrv/classes';
import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react';

/** The parts of the manual that describe the sources (resources/manual/05-sources.md). */
export const SOURCES = {
    model: ['open-meteo', 'Weather history, by Open-Meteo'],
    temperatures: ['temperature-correction', 'How temperatures are corrected'],
    forecast: ['nws', 'National Weather Service'],
    snow: ['snow', 'Measured snow at Big Bear Lake'],
    drought: ['drought', 'U.S. Drought Monitor'],
    elevation: ['elevation', 'USGS elevation'],
    seeds: ['garden-tables', 'Garden tables, University of California'],
    soil: ['soil-survey', 'Soil survey, US Department of Agriculture'],
} as const;
export type Source = keyof typeof SOURCES;

/** One note is open at a time on a page. */
let closeOpen: (() => void) | null = null;

/**
 * A small "i" beside the title of a chart: in a sentence or two where the numbers come from, with a link to the part of the manual
 * that describes each source. A click or tap holds it open; a mouse resting on the icon shows it until the mouse leaves.
 */
export function DataNote({ about, text, sources }: { about: string; text: string; sources: Source[] }) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const held = useRef(false);
    const timer = useRef(0);
    const hold = useRef<HTMLSpanElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const note = useRef<HTMLSpanElement>(null);

    const close = () => {
        window.clearTimeout(timer.current);
        held.current = false;
        setOpen(false);
    };
    const show = () => {
        window.clearTimeout(timer.current);
        if (closeOpen !== close) closeOpen?.();
        closeOpen = close;
        setOpen(true);
    };

    // Kept inside the window: under the icon where it fits, moved left where it does not, above when there is no room below.
    useLayoutEffect(() => {
        const n = note.current;
        if (!open || !n) return;
        n.style.left = '0px';
        n.classList.remove('up');
        const r = n.getBoundingClientRect();
        const edge = document.documentElement.clientWidth - 12;
        n.style.left = `${Math.max(12 - r.left, Math.min(-8, edge - r.right))}px`;
        n.classList.toggle('up', r.bottom > window.innerHeight - 8 && r.top > r.height + 60);
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const key = (e: KeyboardEvent) => {
            if (e.key !== 'Escape') return;
            close();
            button.current?.focus();
        };
        const press = (e: PointerEvent) => {
            if (!hold.current?.contains(e.target as Node)) close();
        };
        window.addEventListener('keydown', key);
        window.addEventListener('pointerdown', press);
        window.addEventListener('resize', close);

        return () => {
            window.removeEventListener('keydown', key);
            window.removeEventListener('pointerdown', press);
            window.removeEventListener('resize', close);
        };
    }, [open]);
    useEffect(() => () => window.clearTimeout(timer.current), []);

    return (
        <span
            className="data-note"
            ref={hold}
            onPointerEnter={(e) => {
                if (e.pointerType !== 'mouse') return;
                window.clearTimeout(timer.current);
                if (!open) timer.current = window.setTimeout(show, 180);
            }}
            onPointerLeave={(e) => {
                if (e.pointerType !== 'mouse') return;
                window.clearTimeout(timer.current);
                if (open && !held.current) timer.current = window.setTimeout(close, 250);
            }}
            onBlur={(e) => {
                if (open && e.relatedTarget && !e.currentTarget.contains(e.relatedTarget)) close();
            }}
        >
            <button
                type="button"
                className="data-note-button"
                ref={button}
                aria-expanded={open}
                aria-controls={open ? id : undefined}
                aria-label={`About this data: ${about}`}
                onClick={() => {
                    if (open && held.current) return close();
                    show();
                    held.current = true;
                }}
            >
                <svg viewBox="0 0 18 18" width="18" height="18" aria-hidden="true">
                    <circle cx="9" cy="9" r="7.6" fill="none" stroke="currentColor" strokeWidth="1.4" />
                    <circle cx="9" cy="5.6" r="1.05" fill="currentColor" />
                    <path d="M9 8.3v4.4" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" />
                </svg>
            </button>
            {open && (
                <span className="data-note-box" id={id} ref={note}>
                    <span>{text}</span>
                    {sources.map((s) => (
                        <a key={s} href={`/manual#source-${SOURCES[s][0]}`} target="_blank" rel="noopener">
                            {SOURCES[s][1]}
                            <span className="data-note-unseen">, opens in a new tab</span>
                        </a>
                    ))}
                </span>
            )}
        </span>
    );
}

/** A heading with its note beside it. */
export function NotedHeading({
    level: Tag = 'h2',
    id,
    className,
    children,
    ...note
}: {
    level?: 'h2' | 'h3';
    id?: string;
    className?: string;
    children: ReactNode;
    about?: string;
    text: string;
    sources: Source[];
}) {
    const about = note.about ?? (typeof children === 'string' ? children : '');

    return (
        <div className={classes('data-note-heading', className)}>
            <Tag id={id}>{children}</Tag>
            <DataNote about={about} text={note.text} sources={note.sources} />
        </div>
    );
}
