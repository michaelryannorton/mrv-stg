import { Key, Words } from '@/components/mrv/town/parts';
import { hideTip, showTip, type At } from '@/lib/mrv/town/svg';
import { droughtWords, DRY, weekLines, yearsLong, type Drought } from '@/lib/mrv/valley/drought';
import { longDay } from '@/lib/mrv/valley/model';
import { useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { useWidth } from './use-width';

const [L, R, T, B] = [42, 8, 30, 26];
const KEYS: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, PageUp: -52, PageDown: 52 };

/** How much of the county is in drought, each week since 2000, with the long stretches marked. */
export function DroughtHistory({ d }: { d: Drought }) {
    const [box, width] = useWidth();
    const svg = useRef<SVGSVGElement>(null);
    const [at, setAt] = useState<number | null>(null);
    const n = d.dates.length;
    const w = Math.max(260, width);
    const wide = w > 560;
    const h = wide ? 300 : 230;
    const fx = (i: number) => L + (i / Math.max(1, n - 1)) * (w - L - R);
    const fy = (v: number) => T + (1 - v / 100) * (h - T - B);
    const shapes = useMemo(
        () => d.share.map((s) => `M${fx(0)} ${fy(0)}${s.map((v, i) => `L${fx(i).toFixed(1)} ${fy(v).toFixed(1)}`).join('')}L${fx(n - 1)} ${fy(0)}Z`),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [d, w],
    );
    const years = [...new Set(d.dates.map((x) => Number(x.slice(0, 4))))].filter((y) => y % (wide ? 2 : 5) === 0);

    const show = (i: number, where: At) => {
        const k = Math.max(0, Math.min(n - 1, i));
        setAt(k);
        showTip(where, `Week of ${longDay(d.dates[k])}`, weekLines(d, k));
    };
    const hide = () => {
        setAt(null);
        hideTip();
    };
    const point = (e: PointerEvent) => {
        const r = svg.current?.getBoundingClientRect();
        if (r) show(Math.round((((e.clientX - r.left) * (w / r.width) - L) / (w - L - R)) * (n - 1)), { x: e.clientX, y: e.clientY });
    };
    const key = (e: KeyboardEvent) => {
        const r = svg.current?.getBoundingClientRect();
        if (!KEYS[e.key] || !r) return;
        e.preventDefault();
        const i = Math.max(0, Math.min(n - 1, (at ?? n - 1) + (at === null ? 0 : KEYS[e.key])));
        show(i, { x: r.left + (fx(i) * r.width) / w, y: r.top + 60 });
    };

    return (
        <>
            <Words>{droughtWords(d)}</Words>
            <div className="card">
                <div
                    className="town-chart"
                    ref={box}
                    tabIndex={0}
                    role="group"
                    aria-label="Drought since 2000, week by week. Left and right arrow keys move by a week, Page Up and Page Down by a year."
                    onKeyDown={key}
                    onBlur={hide}
                >
                    {width > 0 && (
                        <svg
                            ref={svg}
                            viewBox={`0 0 ${w} ${h}`}
                            height={h}
                            aria-hidden="true"
                            onPointerMove={point}
                            onPointerDown={point}
                            onPointerLeave={(e) => e.pointerType !== 'touch' && hide()}
                        >
                            {[0, 50, 100].map((v) => (
                                <g key={v}>
                                    <line x1={L} x2={w - R} y1={fy(v)} y2={fy(v)} stroke="#EBE3D3" />
                                    <text x={L - 7} y={fy(v) + 4} textAnchor="end">
                                        {v}%
                                    </text>
                                </g>
                            ))}
                            {shapes.map((path, k) => (
                                <path key={k} d={path} fill={DRY[k][1]} />
                            ))}
                            <line x1={L} x2={w - R} y1={fy(50)} y2={fy(50)} stroke="#2E2A26" strokeDasharray="3 4" opacity={0.55} />
                            {years.map((y, k) => (
                                <text
                                    key={y}
                                    x={fx(d.dates.findIndex((x) => Number(x.slice(0, 4)) === y))}
                                    y={h - 7}
                                    textAnchor={k ? 'middle' : 'start'}
                                >
                                    {y}
                                </text>
                            ))}
                            {d.runs
                                .filter((r) => r[1] - r[0] >= 100)
                                .map((r) => (
                                    <g key={r[0]}>
                                        <path d={`M${fx(r[0])} ${T - 6}v-5H${fx(r[1])}v5`} fill="none" stroke="#55504A" strokeWidth={1.2} />
                                        <text x={(fx(r[0]) + fx(r[1])) / 2} y={T - 16} textAnchor="middle" className="strong">
                                            {wide ? `${yearsLong(r).toFixed(1)} years` : `${Math.round(yearsLong(r))} yr`}
                                        </text>
                                    </g>
                                ))}
                            {at !== null && <line x1={fx(at)} x2={fx(at)} y1={T} y2={h - B} stroke="#2E2A26" />}
                        </svg>
                    )}
                </div>
                <div className="town-legend">
                    {DRY.map(([name, color]) => (
                        <Key key={name} color={color}>
                            {name}
                        </Key>
                    ))}
                    <span>Brackets mark stretches of about two years or more with half the county in drought.</span>
                </div>
            </div>
        </>
    );
}
