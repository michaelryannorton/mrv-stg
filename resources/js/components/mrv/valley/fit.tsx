import { classes } from '@/lib/mrv/classes';
import { hideTip, showTip } from '@/lib/mrv/town/svg';
import { fits, FITS, fitTop, pile, STARTS, wideOpen, type Fit, type FitKey, type Limits, type ValleyTown } from '@/lib/mrv/valley/model';
import { useMemo, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { useWidth } from './use-width';

/** Four lines of dots, one dot for each town. The ends of a line are dragged to leave out towns with more or less than someone wants. */
export function FitTowns({
    towns,
    townHref,
    compareHref,
}: {
    towns: ValleyTown[];
    townHref: (name: string) => string;
    compareHref: ((names: string[]) => string) | null;
}) {
    const open = useMemo(() => wideOpen(towns), [towns]);
    const [limits, setLimits] = useState<Limits>(open);
    const [hint, setHint] = useState<string | null>(null);
    const ok = towns.filter((t) => fits(t, limits));
    const same = (a: Limits, b: Limits) => FITS.every(({ k }) => a[k][0] === b[k][0] && a[k][1] === b[k][1]);

    return (
        <div className="card">
            <div className="town-seg" role="group" aria-label="Start from">
                {STARTS.map(([name, want]) => (
                    <button
                        key={name}
                        type="button"
                        aria-pressed={same(limits, { ...open, ...want })}
                        onClick={() => setLimits({ ...open, ...want })}
                    >
                        {name}
                    </button>
                ))}
            </div>
            {FITS.map((f) => (
                <Strip
                    key={f.k}
                    f={f}
                    towns={towns}
                    limits={limits}
                    onLimit={(k, v) => setLimits((l) => ({ ...l, [k]: v }))}
                    hint={hint}
                    onHint={setHint}
                />
            ))}
            <p className="valley-count" aria-live="polite">
                {ok.length === towns.length
                    ? `All ${towns.length} towns`
                    : ok.length
                      ? `${ok.length} of ${towns.length} towns`
                      : 'No town fits. Widen one of the lines.'}
            </p>
            <div className="valley-chips">
                {ok.map((t) => (
                    <a
                        key={t.name}
                        href={townHref(t.name)}
                        className={classes(hint === t.name && 'on')}
                        onPointerEnter={() => setHint(t.name)}
                        onPointerLeave={() => setHint(null)}
                        onFocus={() => setHint(t.name)}
                        onBlur={() => setHint(null)}
                    >
                        {t.name}
                    </a>
                ))}
            </div>
            <p className="town-sub valley-next">
                {compareHref && ok.length >= 2 && ok.length <= 4 && (
                    <a href={compareHref(ok.map((t) => t.name))}>Compare these {ok.length} side by side</a>
                )}
                {compareHref && ok.length > 4 && 'Narrow it to four or fewer to compare them side by side.'}
            </p>
        </div>
    );
}

const EDGE = 8;
function Strip({
    f,
    towns,
    limits,
    onLimit,
    hint,
    onHint,
}: {
    f: Fit;
    towns: ValleyTown[];
    limits: Limits;
    onLimit: (k: FitKey, v: [number, number]) => void;
    hint: string | null;
    onHint: (name: string | null) => void;
}) {
    const [box, seen] = useWidth();
    const w = Math.max(240, seen);
    const top = fitTop(f, towns);
    const [a, b] = limits[f.k];
    const r = w > 440 ? 6.5 : 5;
    const fx = (v: number) => EDGE + (v / top) * (w - 2 * EDGE);
    const size = 2 * r + 1;
    const rows = pile(
        towns.map((t) => fx(t[f.k])),
        size,
    );
    const base = 10 + (Math.max(...rows) + 1) * size;
    const h = base + 46;
    const every = top > 100 ? 40 : top > 30 ? 20 : 5;
    const ticks = Array.from({ length: Math.floor(top / every) + 1 }, (_, i) => i * every);

    const set = (side: 0 | 1, v: number) => {
        const to = Math.max(0, Math.min(top, Math.round(v / f.step) * f.step));
        onLimit(f.k, side ? [a, Math.max(to, a)] : [Math.min(to, b), b]);
    };
    const drag = (side: 0 | 1) => (e: PointerEvent<HTMLButtonElement>) => {
        if (!e.currentTarget.hasPointerCapture(e.pointerId) || !box.current) return;
        set(side, ((e.clientX - box.current.getBoundingClientRect().left - EDGE) / (w - 2 * EDGE)) * top);
    };
    const key = (side: 0 | 1) => (e: KeyboardEvent) => {
        const by = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[e.key];
        const to = by ? [a, b][side] + by * f.step : e.key === 'Home' ? 0 : e.key === 'End' ? top : null;
        if (to === null) return;
        e.preventDefault();
        set(side, to);
    };
    const said = a === 0 && b === top ? 'any' : a === 0 ? `up to ${b}` : b === top ? `${a} or more` : `${a} to ${b}`;

    return (
        <>
            <div className="valley-stripname">
                <b>{f.name}</b>
                <span>{said}</span>
            </div>
            <div className="town-chart valley-range" ref={box}>
                {seen > 0 && (
                    <>
                        <svg viewBox={`0 0 ${w} ${h}`} height={h} aria-hidden="true">
                            <rect x={EDGE} y={base + 6} width={w - 2 * EDGE} height={8} rx={4} fill="#E8DCC5" />
                            <rect x={fx(a)} y={base + 6} width={Math.max(0, fx(b) - fx(a))} height={8} fill={f.color} />
                            {ticks.map((v) => (
                                <text key={v} x={fx(v)} y={h - 3} textAnchor={v === 0 ? 'start' : fx(v) > w - 14 ? 'end' : 'middle'}>
                                    {v}
                                </text>
                            ))}
                            {towns.map((t, i) => (
                                <circle
                                    key={t.name}
                                    cx={fx(t[f.k])}
                                    cy={base - r - rows[i] * size}
                                    r={r}
                                    fill={fits(t, limits) ? f.color : '#E3D8C4'}
                                    stroke={hint === t.name ? '#2E2A26' : '#FFFDF9'}
                                    strokeWidth={hint === t.name ? 3 : 1}
                                    onPointerEnter={(e) => {
                                        onHint(t.name);
                                        showTip({ x: e.clientX, y: e.clientY }, t.name, [`${t[f.k]} ${f.unit[t[f.k] === 1 ? 0 : 1]}`]);
                                    }}
                                    onPointerLeave={() => {
                                        onHint(null);
                                        hideTip();
                                    }}
                                />
                            ))}
                        </svg>
                        {([0, 1] as const).map((side) => (
                            <button
                                key={side}
                                type="button"
                                className="grip"
                                role="slider"
                                aria-label={`${f.name}, ${side ? 'at most' : 'at least'}`}
                                aria-valuemin={0}
                                aria-valuemax={top}
                                aria-valuenow={[a, b][side]}
                                // Where both ends are at the far right, the left one is on top, or neither could be moved back.
                                style={{ left: `${(fx([a, b][side]) / w) * 100}%`, top: base - 3, zIndex: side === 0 && a > top / 2 ? 2 : 1 }}
                                onPointerDown={(e) => e.currentTarget.setPointerCapture(e.pointerId)}
                                onPointerMove={drag(side)}
                                onKeyDown={key(side)}
                            />
                        ))}
                    </>
                )}
            </div>
        </>
    );
}
