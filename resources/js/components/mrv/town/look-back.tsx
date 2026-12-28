import { classes } from '@/lib/mrv/classes';
import { drawLook, yearColor, type LookDrawing } from '@/lib/mrv/town/charts';
import { count, M, MLEN, monthOf, MSTART, signed, slotDate, type Town } from '@/lib/mrv/town/days';
import {
    compareTable,
    dragDates,
    endSlot,
    FEW,
    INK,
    lookFacts,
    lookWords,
    MOST,
    PICKED,
    PRESETS,
    settle,
    SHADES,
    sharedName,
    shortDate,
    toggleYear,
    typeDate,
    withDates,
    withYears,
    yearName,
    yearShort,
    yearTable,
    type Facts,
    type Look,
} from '@/lib/mrv/town/look';
import { C, cap, wideText } from '@/lib/mrv/town/svg';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Drawing, Key, Numbers, Ramp, Words } from './parts';

/** "Look back, and compare years": the years, the chart, the dates and the figures. The rules are in lib/mrv/town/look.ts. */
export function LookBack({ t, look, onLook }: { t: Town; look: Look; onLook: (l: Look) => void }) {
    const years = look.years.join();
    // The figures depend on the years and the dates, not on the year picked out or the side shown.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const f = useMemo(() => lookFacts(t, look), [t, years, look.from, look.len]);
    const change = (l: Look) => onLook(settle(t, l));

    const many = look.years.length > 1;
    const lots = look.years.length > FEW;
    const wide = wideText();
    const drawing = useRef<LookDrawing | null>(null);
    const [drawn, setDrawn] = useState<LookDrawing | null>(null);
    const [pointed, setPointed] = useState<number | null>(null);
    const marked = pointed !== null && look.years.includes(pointed) ? pointed : look.focus;
    useEffect(() => drawing.current?.mark(marked), [marked, drawn]);

    // What the chart calls back belongs to the drawing of an earlier render, so it reads the choice of the moment.
    const now = useRef({ look, change });
    now.current = { look, change };
    const onMark = (y: number | null, keep: boolean) => {
        setPointed(keep ? null : y);
        if (keep && y !== null) now.current.change({ ...now.current.look, focus: y });
    };
    const color = (y: number) => yearColor(t, look, y, marked);

    return (
        <>
            <Words live>{lookWords(t, look, f)}</Words>
            <div className="card">
                <div className="town-lookhead">
                    <span className="town-hint">
                        {lots
                            ? 'Select a line or a row to pick out its year.'
                            : many
                              ? 'Select a year again to take it off.'
                              : 'Select another year to compare.'}{' '}
                        <AllYears t={t} look={look} f={f} change={change} />
                    </span>
                    {many && (
                        <div className="town-pair" role="group" aria-label="Highs or lows">
                            {(['hi', 'lo'] as const).map((side) => (
                                <button key={side} type="button" aria-pressed={look.side === side} onClick={() => change({ ...look, side })}>
                                    {side === 'hi' ? 'Highs' : 'Lows'}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
                <YearRow t={t} look={look} f={f} color={color} change={change} />
                <Drawing
                    id="town-look-chart"
                    label="Daily temperatures for the years and dates chosen. Use the left and right arrow keys to move by day."
                    on={[t, years, look.from, look.len, look.side]}
                    draw={(host) => {
                        drawing.current = drawLook(host, t, look, f, onMark);
                        setDrawn(drawing.current);
                    }}
                />
                <div className="town-legend">
                    {!many && (
                        <>
                            <Key color={C.warm}>Unusually warm: warmer than 9 in 10 days around that date</Key>
                            <Key color={C.cool}>Unusually cool</Key>
                            <Key color={C.calm}>In the usual range</Key>
                            <Key color={C.band}>From the usual low to the usual high</Key>
                            {drawn && (
                                <span>
                                    {drawn.weekly
                                        ? 'Each bar is a week, from its average low to its average high. Choose shorter dates to see each day.'
                                        : "Each bar runs from a day's low to its high."}
                                </span>
                            )}
                        </>
                    )}
                    {many &&
                        !lots &&
                        look.years.map((y) => (
                            <Key key={y} line color={INK[look.inks[y]]}>
                                {yearName(look, y)}
                            </Key>
                        ))}
                    {lots && (
                        <>
                            <Key line color={PICKED}>
                                {yearName(look, marked)}
                            </Key>
                            <Ramp colors={SHADES} from="Older" to="Newer" width={90} />
                        </>
                    )}
                    {many && (
                        <>
                            <Key line color={lots ? C.ink : C.calm}>
                                Usual {look.side === 'hi' ? 'high' : 'low'}
                            </Key>
                            {drawn?.cold && (
                                <Key line color={C.soft}>
                                    Freezing, 32°
                                </Key>
                            )}
                            {drawn?.smoothed && <span>Lines are seven-day averages. Choose shorter dates to see each day.</span>}
                        </>
                    )}
                </div>
                <Dates t={t} look={look} change={change} />
                {many ? (
                    <Compare t={t} look={look} f={f} wide={wide} marked={marked} color={color} point={setPointed} pick={(y) => onMark(y, true)} />
                ) : (
                    <Numbers table={() => yearTable(t, look, f)} />
                )}
            </div>
        </>
    );
}

function AllYears({ t, look, f, change }: { t: Town; look: Look; f: Facts; change: (l: Look) => void }) {
    const have = t.years.filter((y) => f.days[y].length).slice(-MOST);
    if (have.length <= FEW) return null;
    const lots = look.years.length > FEW;

    return (
        <button type="button" className="town-plain" onClick={() => change(withYears(look, lots ? [look.focus] : have))}>
            {lots
                ? 'Back to one year'
                : have.length < t.years.length
                  ? `Compare the last ${count(have.length)}`
                  : `Compare all ${count(have.length)}`}
        </button>
    );
}

/** A button for each year with a small column for how far it was from usual in the chosen dates. */
function YearRow({ t, look, f, color, change }: { t: Town; look: Look; f: Facts; color: (y: number) => string; change: (l: Look) => void }) {
    const top = Math.max(2.5, ...t.years.map((y) => Math.abs(f.offs[y] ?? 0)));
    const full = look.years.length >= MOST;

    return (
        <div className="town-years" role="group" aria-label="Years shown, with how far each was from usual in these dates">
            {t.years.map((y) => {
                const v = f.offs[y];
                const on = look.years.includes(y);
                const h = (Math.abs(v ?? 0) / top) * 21;
                const up = (v ?? 0) > 0;
                const part = f.days[y].length < look.len - 1 ? ', in part' : '';

                return (
                    <button
                        key={y}
                        type="button"
                        aria-pressed={on}
                        disabled={v === null || (full && !on)}
                        style={on ? ({ '--ink': color(y) } as React.CSSProperties) : undefined}
                        aria-label={
                            v === null
                                ? `${yearName(look, y)}, no days in these dates`
                                : `${yearName(look, y)}${part}, ${Math.abs(v).toFixed(1)} degrees ${up ? 'warmer' : 'cooler'} than usual`
                        }
                        onClick={() => change(toggleYear(look, y))}
                    >
                        <span className="y">{yearShort(look, y, wideText())}</span>
                        <svg viewBox="0 0 60 44" aria-hidden="true">
                            <line x1="8" x2="52" y1="22" y2="22" stroke={C.calm} />
                            {v !== null && (
                                <path
                                    d={cap(16, 0, 28, h, 3)}
                                    fill={up ? C.warm : C.cool}
                                    transform={up ? `translate(0 ${22 - h})` : `translate(0 ${22 + h}) scale(1 -1)`}
                                />
                            )}
                        </svg>
                        <span className="d">{v === null ? 'no days' : signed(v)}</span>
                    </button>
                );
            })}
        </div>
    );
}

/** The dates: typed, one of the common ones, or chosen on the calendar strip. */
function Dates({ t, look, change }: { t: Town; look: Look; change: (l: Look) => void }) {
    const [error, setError] = useState('');
    const pick = (l: Look) => {
        setError('');
        change(l);
    };

    return (
        <div className="town-dates">
            <div className="town-dateline">
                <span className="town-span">
                    {(['from', 'to'] as const).map((box) => (
                        <DateBox
                            key={box}
                            box={box}
                            value={shortDate(look, box === 'from' ? look.from : endSlot(look))}
                            read={(text) => {
                                const l = typeDate(t, look, box, text);
                                if (l) pick(l);
                                else setError('Type a date such as Jun 1 or 6/1.');
                            }}
                        />
                    ))}
                </span>
                <div className="town-presets" role="group" aria-label="Common dates">
                    {PRESETS.map(([name, from, len]) => (
                        <button
                            key={name}
                            type="button"
                            aria-pressed={look.from === from && look.len === len}
                            onClick={() => pick(withDates(look, from, len))}
                        >
                            {name}
                        </button>
                    ))}
                </div>
            </div>
            <p className="town-hint error" role="status">
                {error}
            </p>
            <Strip look={look} pick={pick} />
            <p className="town-hint">Select a month, or drag to choose any dates.</p>
        </div>
    );
}

function DateBox({ box, value, read }: { box: 'from' | 'to'; value: string; read: (text: string) => void }) {
    const [text, setText] = useState<string | null>(null);
    const done = () => {
        if (text !== null && text.trim() !== value) read(text);
        setText(null);
    };

    return (
        <>
            <label htmlFor={`town-${box}`}>{box === 'from' ? 'From' : 'to'}</label>
            <input
                id={`town-${box}`}
                autoComplete="off"
                spellCheck={false}
                value={text ?? value}
                onChange={(e) => setText(e.target.value)}
                onFocus={(e) => e.target.select()}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') done();
                    if (e.key === 'Escape') setText(null);
                }}
                onBlur={done}
            />
        </>
    );
}

type Drag = { kind: 'a' | 'b' | 'move' | 'new'; x: number; slot: number; look: Look; moved: boolean };
const GRIP_KEYS: Record<string, number> = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1, PageUp: 30, PageDown: -30 };

/** The year as a strip: drag the block or its ends, drag across the open part, or select a month. */
function Strip({ look, pick }: { look: Look; pick: (l: Look) => void }) {
    const strip = useRef<HTMLDivElement>(null);
    const drag = useRef<Drag | null>(null);
    const at = (slot: number) => `${(slot / 366) * 100}%`;
    const end = look.from + look.len;
    const blocks =
        end > 366
            ? [
                  [look.from, 366],
                  [0, end - 366],
              ]
            : [[look.from, end]];

    const slotUnder = (e: PointerEvent) => {
        const r = (strip.current as HTMLDivElement).getBoundingClientRect();
        return Math.max(0, Math.min(366, ((e.clientX - r.left) / r.width) * 366));
    };
    const down = (e: PointerEvent<HTMLDivElement>) => {
        if (e.button) return;
        const part = (e.target as HTMLElement).dataset.part;
        const kind = part === 'a' || part === 'b' ? part : part === 'block' && look.len < 366 ? 'move' : 'new';
        drag.current = { kind, x: e.clientX, slot: slotUnder(e), look, moved: false };
        strip.current?.setPointerCapture(e.pointerId);
    };
    const move = (e: PointerEvent) => {
        const d = drag.current;
        if (!d || (!d.moved && Math.abs(e.clientX - d.x) < 5)) return;
        d.moved = true;
        // From the choice the drag began with, so that nothing is lost on the way.
        const l = dragDates(d.look, d.kind, d.slot, slotUnder(e));
        if (l.from !== look.from || l.len !== look.len) pick(l);
    };
    const up = () => {
        const d = drag.current;
        drag.current = null;
        if (!d || d.moved || d.kind === 'a' || d.kind === 'b') return;
        const m = monthOf(Math.min(365, Math.floor(d.slot)));
        pick(withDates(look, MSTART[m], MLEN[m]));
    };
    const grip = (part: 'a' | 'b') => {
        const slot = part === 'a' ? look.from : endSlot(look);

        return (
            <button
                type="button"
                className="grip"
                data-part={part}
                role="slider"
                aria-label={part === 'a' ? 'First date' : 'Last date'}
                aria-valuemin={1}
                aria-valuemax={366}
                aria-valuenow={slot + 1}
                aria-valuetext={slotDate(slot)}
                style={{ left: part === 'a' ? at(look.from) : at(end > 366 ? end - 366 : end) }}
                onKeyDown={(e: KeyboardEvent) => {
                    const go = GRIP_KEYS[e.key];
                    if (!go) return;
                    e.preventDefault();
                    const len = look.len + (part === 'a' ? -go : go);
                    if (len >= 3 && len <= 366) pick(withDates(look, part === 'a' ? look.from + go : look.from, len));
                }}
            />
        );
    };

    return (
        <div
            className="town-strip"
            ref={strip}
            onPointerDown={down}
            onPointerMove={move}
            onPointerUp={up}
            onPointerCancel={() => (drag.current = null)}
        >
            {blocks.map(([a, b], k) => (
                <div key={k} className="block" data-part="block" style={{ left: at(a), width: at(b - a) }} />
            ))}
            <div className="months" aria-hidden="true">
                {M.map((name, m) => (
                    <span
                        key={name}
                        style={{ flex: `${MLEN[m]} 0 0` }}
                        className={classes((MSTART[m] + 14 - look.from + 366) % 366 < look.len && 'in')}
                    >
                        {wideText() ? name : name[0]}
                    </span>
                ))}
            </div>
            {grip('a')}
            {grip('b')}
        </div>
    );
}

/** The figures of the chosen years: a row for each year, or a column for each of two or three on a phone. */
function Compare({
    t,
    look,
    f,
    wide,
    marked,
    color,
    point,
    pick,
}: {
    t: Town;
    look: Look;
    f: Facts;
    wide: boolean;
    marked: number;
    color: (y: number) => string;
    point: (y: number | null) => void;
    pick: (y: number) => void;
}) {
    const { heads, rows } = compareTable(t, look, f, wide);
    const lots = look.years.length > FEW;
    const down = wide || lots;
    const name = (y: number) => {
        const swatch = <i style={{ background: color(y) }} />;
        if (!lots) {
            return (
                <>
                    {swatch}
                    {yearShort(look, y, wide)}
                </>
            );
        }

        return (
            <button type="button" className="town-pickyear" aria-pressed={y === marked}>
                {swatch}
                {yearShort(look, y, wide)}
            </button>
        );
    };

    return (
        <div className={classes('town-table town-compare', lots && 'many')}>
            <table>
                {f.uneven && <caption>{sharedName(look, f)} in each year</caption>}
                <thead>
                    <tr>
                        <td />
                        {(down ? heads : look.years).map((h) => (
                            <th key={h} scope="col">
                                {typeof h === 'number' ? name(h) : h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {down
                        ? look.years.map((y, n) => (
                              <tr
                                  key={y}
                                  className={classes(lots && y === marked && 'on')}
                                  onClick={lots ? () => pick(y) : undefined}
                                  onPointerEnter={lots ? () => point(y) : undefined}
                                  onPointerLeave={lots ? () => point(null) : undefined}
                              >
                                  <th scope="row">{name(y)}</th>
                                  {rows[n].map((v, k) => (
                                      <td key={k}>{v}</td>
                                  ))}
                              </tr>
                          ))
                        : heads.map((h, k) => (
                              <tr key={h}>
                                  <th scope="row">{h}</th>
                                  {look.years.map((y, n) => (
                                      <td key={y}>{rows[n][k]}</td>
                                  ))}
                              </tr>
                          ))}
                </tbody>
            </table>
        </div>
    );
}
