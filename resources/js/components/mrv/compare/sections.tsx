import { DataTable, Drawing, Key, Numbers, Ramp, Words } from '@/components/mrv/town/parts';
import { averaged, drawAlike, drawApart, drawBack, drawScale, drawThrough, drawWeek } from '@/lib/mrv/compare/charts';
import {
    apartOf,
    daysOf,
    endOf,
    RANGES,
    SCALES,
    tally,
    twins,
    windowOf,
    yearValues,
    type Choices,
    type Placed,
    type Side,
    type YearMeasure,
} from '@/lib/mrv/compare/model';
import {
    alikeWords,
    backWords,
    byDate,
    dayWords,
    oftenWords,
    rangeWords,
    scaleWords,
    sharedDates,
    showYear,
    throughWords,
    weekWords,
    wetWords,
    YEAR_MEASURES,
} from '@/lib/mrv/compare/words';
import { deg, known, list, MONTHS, MSTART } from '@/lib/mrv/town/days';
import { HEAT, weekdayOf, type ValleyTown, type Week } from '@/lib/mrv/valley/model';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';

const inks = (who: Placed[]) => who.map((t) => `${t.id} ${t.ink}`).join();
const Names = ({ who, line = false }: { who: Placed[]; line?: boolean }) =>
    who.map((t) => (
        <Key key={t.id} color={t.ink} line={line}>
            {t.name}
        </Key>
    ));

/** Buttons of which one is chosen. */
function Pick<T extends string>({
    label,
    options,
    value,
    onPick,
    className,
}: {
    label: string;
    options: Array<[T, string]>;
    value: T;
    onPick: (v: T) => void;
    className: string;
}) {
    return (
        <div className={className} role="group" aria-label={label}>
            {options.map(([key, name]) => (
                <button key={key} type="button" aria-pressed={key === value} onClick={() => onPick(key)}>
                    {name}
                </button>
            ))}
        </div>
    );
}

export function InAYear({ who, towns }: { who: Placed[]; towns: ValleyTown[] }) {
    const same = twins(who);

    return (
        <>
            <Words>{scaleWords(who, towns)}</Words>
            <div className="card">
                <div className="compare-scales">
                    {SCALES.filter((s) => who.every((t) => known(s.get(t)))).map((s) => (
                        <div key={s.name}>
                            <h3>{s.name}</h3>
                            <Drawing draw={(host) => drawScale(host, s, who, towns)} on={[inks(who), towns]} />
                        </div>
                    ))}
                </div>
                {same.map((pair) => (
                    <p key={pair.join()} className="town-hint compare-same">
                        The weather model gives {list(pair)} the same rain and wind, because they share one point of it. Only their temperatures
                        differ here.
                    </p>
                ))}
            </div>
        </>
    );
}

export function ThroughTheYear({ sides, measure, onMeasure }: { sides: Side[]; measure: YearMeasure; onMeasure: (m: YearMeasure) => void }) {
    const show = showYear(measure);
    const table = () => {
        const values = sides.map((s) => yearValues(s.town, measure));
        return {
            heads: [byDate(measure) ? 'Middle of the month' : measure === 'rain' ? 'Inches' : 'Days', ...sides.map((s) => s.name)],
            rows: MONTHS.map((m, i) => [m, ...values.map((v) => show(v[byDate(measure) ? MSTART[i] + 14 : i]))]),
        };
    };

    return (
        <>
            <Words live>{throughWords(sides, measure)}</Words>
            <div className="card">
                <div className="compare-controls">
                    <div className="town-legend">
                        <Names who={sides} line={byDate(measure)} />
                    </div>
                    <Pick label="What to show" className="town-presets" options={YEAR_MEASURES} value={measure} onPick={onMeasure} />
                </div>
                <Drawing
                    id="compare-through"
                    label="What is usual through the year. Use the left and right arrow keys to read the dates."
                    on={[sides, measure]}
                    draw={(host) => drawThrough(host, sides, measure)}
                />
                <Numbers key={measure} table={table} />
            </div>
        </>
    );
}

const JULY_15 = MSTART[6] + 14;
export function AsWarm({ sides }: { sides: Side[] }) {
    const [town, setTown] = useState<number | null>(null);
    const [slot, setSlot] = useState(JULY_15);
    // The second town until another is chosen; the one chosen may have been taken away.
    const place = sides.findIndex((s) => s.id === town);
    const from = place < 0 ? 1 : place;
    const at = useRef(slot);
    at.current = slot;

    return (
        <>
            <Words live>{alikeWords(sides, from, slot)}</Words>
            <div className="card">
                <div className="compare-from">
                    <span id="compare-from">Pick a date in</span>
                    <div className="town-seg" role="group" aria-labelledby="compare-from">
                        {sides.map((s, i) => (
                            <button key={s.id} type="button" aria-pressed={i === from} onClick={() => setTown(s.id)}>
                                <i style={{ background: s.ink }} />
                                {s.name}
                            </button>
                        ))}
                    </div>
                </div>
                <Drawing id="compare-alike" on={[sides, from]} draw={(host) => void drawAlike(host, sides, from, at.current, setSlot)} />
                <div className="town-legend">
                    <Ramp colors={Array.from({ length: 9 }, (_, k) => HEAT(15 + (93 * k) / 8))} from="15°" to="108°" width={150} />
                    <span>The numbers are the usual high in the middle of each month.</span>
                </div>
            </div>
        </>
    );
}

/** A kind of alert, and the towns it covers. */
export type Alerts = Array<{ event: string; towns: string[] }>;
export function ThisWeek({
    who,
    week,
    alerts,
    missing,
    townHref,
}: {
    who: Placed[];
    week: Week;
    alerts: Alerts;
    missing: string[];
    townHref: (name: string) => string;
}) {
    const [cold, setCold] = useState(false);
    const dates = sharedDates(who, week);
    const table = () => ({
        heads: ['', ...who.map((t) => t.name)],
        rows: dates.map((d) => [
            d === week.from ? 'Today' : weekdayOf(d),
            ...who.map((t) => {
                const f = week.at(t.id, d);
                return `${deg(f?.hi as number)}${f?.night == null ? '' : `, then ${deg(f.night)}`}; ${f?.rain ?? 0}%; wind to ${f?.gust ?? 0} mph`;
            }),
        ]),
    });

    return (
        <>
            <Words>{weekWords(who, week)}</Words>
            {alerts.map((a) => (
                <p key={a.event} className="town-say compare-alert">
                    <b>{a.event}</b> in{' '}
                    {a.towns.map((name, i) => (
                        <span key={name}>
                            {i > 0 && (i === a.towns.length - 1 ? ' and ' : ', ')}
                            <a href={townHref(name)}>{name}</a>
                        </span>
                    ))}
                    , from the National Weather Service.
                </p>
            ))}
            <div className="card">
                <div className="town-legend top">
                    <Names who={who} />
                    {cold && (
                        <span>
                            <svg className="compare-dash" viewBox="0 0 22 8" width="22" height="8" aria-hidden="true">
                                <path d="M0 4h22" stroke="#2A6FB0" strokeWidth="1.5" strokeDasharray="3 4" />
                            </svg>
                            Freezing
                        </span>
                    )}
                </div>
                <Drawing id="compare-week" on={[inks(who), week]} draw={(host) => setCold(drawWeek(host, who, week))} />
                {missing.length > 0 && <p className="town-hint">There is no forecast for {list(missing)} right now.</p>}
                <Numbers table={table} />
            </div>
        </>
    );
}

export function HowOften({ sides }: { sides: Side[] }) {
    const [town, setTown] = useState<number | null>(null);
    const a = sides[0];
    const b = sides.slice(1).find((s) => s.id === town) ?? sides[1];
    const x = useMemo(() => apartOf(a.town, b.town), [a.town, b.town]);
    const range = rangeWords(b.name, x);
    const kinds: Array<[string, number, string]> = [
        [a.ink, x.wet[0], `only in ${a.name}`],
        ['#8FA9C4', x.wet[1], 'in both'],
        [b.ink, x.wet[2], `only in ${b.name}`],
    ];

    return (
        <>
            <Words live>{oftenWords(a.name, b.name, x)}</Words>
            {sides.length > 2 && (
                <div className="town-seg" role="group" aria-label="Which two towns">
                    {sides.slice(1).map((s) => (
                        <button key={s.id} type="button" aria-pressed={s === b} onClick={() => setTown(s.id)}>
                            {a.name} and {s.name}
                        </button>
                    ))}
                </div>
            )}
            <div className="town-two">
                <div className="card">
                    <h3>The gap, day by day</h3>
                    <p className="town-sub">{range}</p>
                    <Drawing
                        id="compare-gap"
                        on={[a, b, x]}
                        draw={(host) => drawApart(host, a, b, x, `${range} Days a year by the difference in highs.`)}
                    />
                    <div className="town-legend">
                        <span>Days a year, by how far apart the two highs are.</span>
                        <Key color={a.ink}>{a.name} warmer</Key>
                        <Key color={b.ink}>{b.name} warmer</Key>
                    </div>
                </div>
                <div className="card">
                    <h3>Wet days</h3>
                    <p className="town-sub">{wetWords(a.name, b.name, x.wet)}</p>
                    <div className="compare-drops" aria-hidden="true">
                        {kinds.flatMap(([ink, n], k) => Array.from({ length: n }, (_, i) => <i key={`${k} ${i}`} style={{ background: ink }} />))}
                    </div>
                    <ul className="compare-wet">
                        {kinds.map(([ink, n, where]) => (
                            <li key={where}>
                                <i style={{ background: ink }} />
                                <b>{n}</b>
                                <span>
                                    {n === 1 ? 'day' : 'days'} {where}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>
        </>
    );
}

export function LookBack({ sides, choices, change }: { sides: Side[]; choices: Choices; change: (part: Partial<Choices>) => void }) {
    const days = daysOf(sides);
    const span = useMemo(() => windowOf(choices, days), [choices, days]);
    const { side } = choices;
    const phone = useNarrow();
    const heads = phone ? ['High', 'Low', 'Rain, in', 'Gust, mph'] : ['Average high', 'Average low', 'Rain, inches', 'Strongest gust, mph'];
    const cell = (v: number, show: (v: number) => string) => (known(v) ? show(v) : 'no data');

    return (
        <>
            <Words live>{`${backWords(sides, span, side)}${averaged(span) ? ' The lines are seven-day averages.' : ''}`}</Words>
            <div className="card">
                <div className="compare-controls">
                    <Pick
                        label="How long"
                        className="town-presets"
                        options={RANGES.map(([k, name]): [Choices['range'], string] => [k, name])}
                        value={choices.range}
                        // The last date stays where it is.
                        onPick={(range) => change({ range, to: endOf(windowOf({ range, to: endOf(span, days) }, days), days) })}
                    />
                    <Pick
                        label="Highs or lows"
                        className="town-pair"
                        options={[
                            ['high', 'Highs'],
                            ['low', 'Lows'],
                        ]}
                        value={side}
                        onPick={(v) => change({ side: v })}
                    />
                </div>
                <Timeline sides={sides} days={days} span={span} onMove={(at) => change({ to: endOf({ at, len: span.len }, days) })} />
                <p className="town-hint">Drag the window, or select a place on the line.</p>
                <div className="town-legend compare-gap">
                    <Names who={sides} line />
                </div>
                <Drawing
                    id="compare-back"
                    label="The temperatures of the days chosen. Use the left and right arrow keys to move by day."
                    on={[sides, span, side]}
                    draw={(host) => drawBack(host, sides, span, side)}
                />
                <DataTable
                    heads={['', ...heads]}
                    rows={sides.map((s) => {
                        const v = tally(s.town, span);
                        return [s.name, cell(v.hi, deg), cell(v.lo, deg), v.rain.toFixed(1), cell(v.gust, (g) => String(Math.round(g)))];
                    })}
                />
            </div>
        </>
    );
}

function useNarrow() {
    const [narrow, setNarrow] = useState(false);
    useEffect(() => {
        const q = window.matchMedia('(max-width: 640px)');
        const read = () => setNarrow(q.matches);
        read();
        q.addEventListener('change', read);

        return () => q.removeEventListener('change', read);
    }, []);

    return narrow;
}

const STEPS: Record<string, number> = { ArrowLeft: -7, ArrowDown: -7, ArrowRight: 7, ArrowUp: 7, PageDown: -365, PageUp: 365 };
/** Every day since 2017 as one line, with a window over the dates shown. */
function Timeline({ sides, days, span, onMove }: { sides: Side[]; days: number; span: { at: number; len: number }; onMove: (at: number) => void }) {
    const box = useRef<HTMLDivElement>(null);
    const hold = useRef<number | null>(null);
    const t = sides[0].town;
    const years = t.years
        .map((y) => {
            const mine = t.days.filter((d) => d.y === y && d.i < days);
            return { y, from: mine[0]?.i ?? days, n: mine.length };
        })
        .filter((y) => y.n);
    const part = (n: number) => `${(n / days) * 100}%`;
    const under = (e: PointerEvent) => {
        const r = (box.current as HTMLDivElement).getBoundingClientRect();
        return ((e.clientX - r.left) / r.width) * days;
    };
    const go = (at: number) => {
        const to = Math.max(0, Math.min(days - span.len, Math.round(at)));
        if (to !== span.at) onMove(to);
    };
    const end = () => {
        hold.current = null;
    };

    return (
        <div
            className="town-strip compare-line"
            ref={box}
            onPointerDown={(e: PointerEvent<HTMLDivElement>) => {
                if (e.button) return;
                const v = under(e);
                // A press on the window keeps hold of it where it was pressed; elsewhere the window comes to the pointer.
                hold.current = (e.target as HTMLElement).getAttribute('role') === 'slider' ? v - span.at : span.len / 2;
                box.current?.setPointerCapture(e.pointerId);
                go(v - hold.current);
            }}
            onPointerMove={(e) => {
                if (hold.current !== null) go(under(e) - hold.current);
            }}
            onPointerUp={end}
            onPointerCancel={end}
        >
            {years.map(({ y, from, n }) => (
                <span key={y} className="year" style={{ left: part(from), width: part(n) }} aria-hidden="true">
                    <span className="long">{y}</span>
                    <span className="brief">’{String(y).slice(2)}</span>
                </span>
            ))}
            <div
                className="window"
                role="slider"
                tabIndex={0}
                aria-label="Dates shown"
                aria-valuemin={0}
                aria-valuemax={days - span.len}
                aria-valuenow={span.at}
                aria-valuetext={`${dayWords(t, span.at)} to ${dayWords(t, span.at + span.len - 1)}`}
                style={{ left: part(span.at), width: part(span.len) }}
                onKeyDown={(e: KeyboardEvent) => {
                    const by = STEPS[e.key];
                    if (!by) return;
                    e.preventDefault();
                    go(span.at + by);
                }}
            />
        </div>
    );
}
