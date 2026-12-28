import { Numbers, Ramp, Words } from '@/components/mrv/town/parts';
import { classes } from '@/lib/mrv/classes';
import { M } from '@/lib/mrv/town/days';
import { steps } from '@/lib/mrv/town/svg';
import {
    datesFor,
    GROUPS,
    inkOn,
    layMap,
    least,
    MEASURES,
    most,
    nameDots,
    rampColors,
    shortDay,
    slope,
    valueOf,
    weekdayOf,
    type Choice,
    type Group,
    type Measure,
    type MeasureKey,
    type Mode,
    type Point,
    type ValleyTown,
    type Week,
} from '@/lib/mrv/valley/model';
import { heightWords, mapWords, pointsOf, tableOf, townWords } from '@/lib/mrv/valley/words';
import { useMemo, useState, type ReactNode } from 'react';
import { useWidth } from './use-width';

/** `waiting` until the forecast arrives, null when it did not. */
export type WeekState = Week | 'waiting' | null;
const NONE = '#EDE6D8';

/** A day of this week, or a month of a usual year, on a map and against height. The two charts share what is picked. */
export function PickDay({
    towns,
    week,
    month,
    townHref,
}: {
    towns: ValleyTown[];
    week: WeekState;
    month: number;
    townHref: (name: string) => string;
}) {
    const [mode, setMode] = useState<Mode>('week');
    const [m, setM] = useState<MeasureKey>('hi');
    const [date, setDate] = useState<string | null>(null);
    const [at, setAt] = useState(month);
    const [pin, setPin] = useState<string | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const [group, setGroup] = useState<Group | null>(null);

    const ready = week === 'waiting' ? null : week;
    // Without a forecast the page still says what is usual.
    const shown: Mode = week === null ? 'year' : mode;
    const dates = ready ? datesFor(ready, m) : [];
    const choice: Choice = { mode: shown, m, month: at, date: date && dates.includes(date) ? date : (dates[0] ?? '') };
    const points = pointsOf(towns, choice, ready);
    const waiting = shown === 'week' && !ready;
    const measure = MEASURES[shown][m];
    const on = over ?? pin;
    const town = towns.find((t) => t.name === on);
    const charts = {
        towns,
        choice,
        week: ready,
        measure,
        on,
        group,
        onOver: setOver,
        onPin: (name: string) => setPin((p) => (p === name ? null : name)),
    };

    return (
        <>
            {waiting ? (
                <p className="town-say" role="status">
                    Reading this week's forecast…
                </p>
            ) : (
                <Words live>{mapWords(points, choice, ready)}</Words>
            )}
            <div className="card">
                <div className="valley-controls">
                    <div className="town-pair" role="group" aria-label="Forecast or usual weather">
                        <button type="button" aria-pressed={shown === 'week'} disabled={week === null} onClick={() => setMode('week')}>
                            This week
                        </button>
                        <button type="button" aria-pressed={shown === 'year'} onClick={() => setMode('year')}>
                            A usual year
                        </button>
                    </div>
                    <div className="town-presets" role="group" aria-label="What to show">
                        {(Object.keys(MEASURES[shown]) as MeasureKey[]).map((k) => (
                            <button key={k} type="button" aria-pressed={m === k} onClick={() => setM(k)}>
                                {MEASURES[shown][k].name}
                            </button>
                        ))}
                    </div>
                </div>
                {week === null && (
                    <p className="town-hint">The Weather Service did not answer, so this is a usual month. Please try again in a few minutes.</p>
                )}
                <div className={classes('valley-times', shown === 'year' && 'many')} role="group" aria-label={shown === 'week' ? 'Day' : 'Month'}>
                    {shown === 'week'
                        ? dates.map((d) => (
                              <button key={d} type="button" aria-pressed={d === choice.date} onClick={() => setDate(d)}>
                                  {d === ready?.from ? (m === 'lo' ? 'Tonight' : 'Today') : weekdayOf(d).slice(0, 3)}
                                  <small>
                                      <span className="long">{shortDay(d).slice(0, 4)}</span>
                                      {shortDay(d).slice(4)}
                                  </small>
                              </button>
                          ))
                        : M.map((name, i) => (
                              <button key={name} type="button" aria-pressed={i === at} onClick={() => setAt(i)}>
                                  <span className="long">{name}</span>
                                  <span className="short" aria-hidden="true">
                                      {name[0]}
                                  </span>
                              </button>
                          ))}
                </div>

                <div className="valley-groups">
                    {GROUPS.map(([g, name]) => {
                        const mine = points.filter((p) => p.t.group === g);
                        const n = towns.filter((t) => t.group === g).length;
                        const [a, b] = mine.length ? [measure.show(least(mine).v), measure.show(most(mine).v)] : ['–', '–'];
                        return (
                            <button key={g} type="button" aria-pressed={group === g} onClick={() => setGroup(group === g ? null : g)}>
                                <span className="v">
                                    {a === b ? a : `${a} to ${b}`}
                                    {measure.unit && mine.length > 0 && <small> {measure.unit}</small>}
                                </span>
                                <span className="l">
                                    <b>{name}</b>, {n} towns
                                </span>
                            </button>
                        );
                    })}
                </div>

                <div className="valley-picked" aria-live="polite">
                    {town ? (
                        <>
                            <b>{town.name}</b>
                            <span>{town.ft.toLocaleString('en-US')} feet</span>
                            <span>{townWords(town, choice, ready)}</span>
                            <a href={townHref(town.name)}>Open in Weather by Town</a>
                        </>
                    ) : (
                        <span>Select a town to find it in both charts and read its figures.</span>
                    )}
                </div>

                <div className="valley-views">
                    <div>
                        <h3>Where</h3>
                        <p className="town-sub">One mark for each of the {towns.length} towns.</p>
                        <TownMap {...charts} />
                    </div>
                    <div>
                        <h3>How high up</h3>
                        <p className="town-sub">{heightWords(points, choice)}</p>
                        <HeightChart {...charts} points={points} />
                    </div>
                </div>
                <div className="town-legend">
                    <Ramp colors={rampColors(measure)} from={measure.words[0]} to={measure.words[1]} />
                    {measure.note && <span>{measure.note}</span>}
                </div>
                {!waiting && <Numbers table={() => tableOf(towns, choice, ready)} />}
            </div>
        </>
    );
}

interface Shared {
    towns: ValleyTown[];
    choice: Choice;
    week: Week | null;
    measure: Measure;
    on: string | null;
    group: Group | null;
    onOver: (name: string | null) => void;
    onPin: (name: string) => void;
}
/** One town in a chart. The charts are pictures for a screen reader; the table under them has the same numbers. */
function Town({ t, chart, children }: { t: ValleyTown; chart: Shared; children: ReactNode }) {
    return (
        <g
            className={classes('valley-town', chart.on === t.name && 'on', faded(t, chart) && 'off')}
            onPointerEnter={(e) => e.pointerType === 'mouse' && chart.onOver(t.name)}
            onPointerLeave={() => chart.onOver(null)}
            onClick={() => chart.onPin(t.name)}
        >
            {children}
        </g>
    );
}
/** Faded: a group is picked and this town is not of it. */
const faded = (t: ValleyTown, chart: Shared) => chart.group !== null && chart.group !== t.group && chart.on !== t.name;
/** The one that is on goes last, so that no other lies over it. */
const lastOn = (towns: ValleyTown[], on: string | null) => [...towns].sort((a, b) => Number(a.name === on) - Number(b.name === on));

function TownMap(chart: Shared) {
    const [box, width] = useWidth();
    const { towns, choice, week, measure } = chart;
    const lay = useMemo(() => (width ? layMap(towns, Math.max(260, width)) : null), [towns, width]);

    return (
        <div className="town-chart valley-map" ref={box}>
            {lay && (
                <svg
                    viewBox={`0 0 ${lay.width} ${lay.height}`}
                    height={lay.height}
                    role="img"
                    aria-label={`Map of the ${towns.length} towns with the chosen value for each. The table below has the same numbers.`}
                >
                    <rect width={lay.width} height={lay.height} rx={10} className="ground" />
                    {lay.land.map((l) => (
                        <text key={l.name} x={l.x} y={l.y} className="land">
                            {l.name}
                        </text>
                    ))}
                    {lay.marks.map((p, i) =>
                        Math.hypot(p.x - p.x0, p.y - p.y0) > 9 ? (
                            <g key={towns[i].name} className={classes('valley-way', faded(towns[i], chart) && 'off')}>
                                <line x1={p.x} y1={p.y} x2={p.x0} y2={p.y0} stroke="#A79C8A" />
                                <circle cx={p.x0} cy={p.y0} r={2} fill="#55504A" />
                            </g>
                        ) : null,
                    )}
                    <path d={`M12 ${lay.height - 18}v4h${lay.bar}v-4`} fill="none" stroke="#55504A" strokeWidth={1.2} />
                    <text x={12 + lay.bar / 2} y={lay.height - 21} textAnchor="middle">
                        20 miles
                    </text>
                    {lastOn(towns, chart.on).map((t) => {
                        const p = lay.marks[towns.indexOf(t)];
                        const v = valueOf(t, choice, week);
                        const color = v === null ? NONE : measure.color(v);
                        const label = lay.labels.get(t.name);
                        // The name of the one that is on shows wherever it falls.
                        const name = label ?? (chart.on === t.name ? { x: p.x, y: p.y - lay.h / 2 - 5, anchor: 'middle' as const } : null);
                        return (
                            <Town key={t.name} t={t} chart={chart}>
                                {!lay.big && <circle cx={p.x} cy={p.y} r={12} fill="transparent" />}
                                <rect
                                    x={p.x - lay.w / 2}
                                    y={p.y - lay.h / 2}
                                    width={lay.w}
                                    height={lay.h}
                                    rx={lay.h / 2}
                                    fill={color}
                                    className="mark"
                                />
                                {lay.big && (
                                    <text x={p.x} y={p.y + 4.5} className="value" style={{ fill: inkOn(color) }}>
                                        {v === null ? '–' : measure.show(v)}
                                    </text>
                                )}
                                {name && (
                                    <text
                                        x={name.x}
                                        y={name.y}
                                        textAnchor={name.anchor}
                                        className={classes('name', !label && 'halo')}
                                        style={{ fontSize: lay.size }}
                                    >
                                        {lay.big || v === null ? t.name : `${t.name} ${measure.show(v)}`}
                                    </text>
                                )}
                            </Town>
                        );
                    })}
                </svg>
            )}
        </div>
    );
}

const FEET = [1000, 2000, 3000, 4000, 5000, 6000, 7000];
function HeightChart({ points, ...chart }: Shared & { points: Point[] }) {
    const [box, width] = useWidth();
    const { towns, choice, week, measure, on } = chart;
    // The scale holds every day, or every month, so that the dots move and the scale does not.
    const [a, b, step] = useMemo(() => {
        const c = { ...choice };
        const all =
            c.mode === 'year'
                ? towns.flatMap((t) => t[c.m])
                : week
                  ? datesFor(week, c.m).flatMap((date) => pointsOf(towns, { ...c, date }, week).map((p) => p.v))
                  : [0, 100];
        const from = measure.zero ? 0 : Math.floor((Math.min(...all) - 2) / 10) * 10;
        const to = measure.top ?? Math.max(...all);
        const by = to - from > 60 ? 20 : to - from > 25 ? 10 : to - from > 10 ? 5 : to - from > 4 ? 2 : 1;
        return [from, Math.max(from + by, Math.ceil(to / by) * by), by];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [towns, week, choice.mode, choice.m, measure]);

    const w = Math.max(260, width);
    const wide = w > 340;
    const h = wide ? 400 : 300;
    const [L, R, T, B] = [40, 14, 16, 40];
    const fx = (ft: number) => L + ((ft - 1000) / 6000) * (w - L - R);
    const fy = (v: number) => T + ((b - v) / (b - a)) * (h - T - B);
    const temp = choice.m === 'hi' || choice.m === 'lo';
    const line = points.length > 2 ? slope(points) : null;
    const dots = points.map((p) => ({ name: p.t.name, x: fx(p.t.ft), y: fy(p.v) }));
    const names = points.length ? nameDots(dots, [least(points).t.name, most(points).t.name], [42, 2, w - 2, fy(a) + 2]) : [];

    return (
        <div className="town-chart" ref={box}>
            {width > 0 && (
                <svg
                    viewBox={`0 0 ${w} ${h}`}
                    height={h}
                    role="img"
                    aria-label={`${measure.name} against height above sea level, one dot for each town. The table below has the same numbers.`}
                >
                    {steps(a, b, step).map((v) => (
                        <g key={v}>
                            <line x1={L} x2={w - R} y1={fy(v)} y2={fy(v)} stroke="#EBE3D3" />
                            <text x={L - 7} y={fy(v) + 4} textAnchor="end">
                                {temp ? `${v}°` : measure.top === 100 ? `${v}%` : v}
                            </text>
                        </g>
                    ))}
                    {FEET.filter((ft) => wide || ft % 2000 === 1000).map((ft) => (
                        <text key={ft} x={fx(ft)} y={h - B + 20} textAnchor={ft === 7000 ? 'end' : 'middle'}>
                            {ft.toLocaleString('en-US')}
                        </text>
                    ))}
                    <text x={(L + w - R) / 2} y={h - 4} textAnchor="middle">
                        feet above sea level{measure.unit ? `; ${measure.unit} up the side` : ''}
                    </text>
                    {temp && line && Math.abs(line.r) >= 0.65 && (
                        <line
                            x1={fx(1100)}
                            x2={fx(6900)}
                            y1={fy(line.at(1100))}
                            y2={fy(line.at(6900))}
                            stroke="#A79C8A"
                            strokeWidth={1.5}
                            strokeDasharray="2 5"
                            strokeLinecap="round"
                        />
                    )}
                    {lastOn(towns, on).map((t) => {
                        const p = points.find((q) => q.t === t);
                        return p ? (
                            <Town key={t.name} t={t} chart={chart}>
                                <g className="moves" style={{ transform: `translate(${fx(t.ft)}px, ${fy(p.v)}px)` }}>
                                    <circle r={13} fill="transparent" />
                                    <circle r={(wide ? 6.5 : 5) + (on === t.name ? 2.5 : 0)} fill={measure.color(p.v)} className="dot" />
                                </g>
                            </Town>
                        ) : null;
                    })}
                    {names.map((n) => (
                        <text
                            key={n.name}
                            x={n.x}
                            y={n.y}
                            textAnchor={n.anchor}
                            className={classes('name halo valley-way', towns.some((t) => t.name === n.name && faded(t, chart)) && 'off')}
                        >
                            {n.name}
                        </text>
                    ))}
                </svg>
            )}
        </div>
    );
}
