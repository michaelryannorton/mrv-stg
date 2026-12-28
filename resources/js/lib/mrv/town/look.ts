/**
 * "Look back, and compare years": which years and which dates are chosen, and what the figures for them say. The chart that draws
 * them is in charts.ts; the controls are in components/mrv/town/look-back.tsx.
 */
import { count, deg, inches, indexOf, M, mean, MLEN, monthOf, MONTHS, MSTART, plural, signed, slotDate, slotShort, sum, type Town } from './days';

/** The most years at once. */
export const MOST = 10;
/** Checked for color blindness on the card color, all pairs. No set of four that was tried passed. */
export const INK = ['#D9731A', '#2A6FB0', '#8A2466'];
/** Up to this many years each has a color; past it, lines run from light to dark by age and one is picked out in PICKED. */
export const FEW = INK.length;
export const SHADES = ['#8FB1D4', '#4678AC', '#0F4270'];
export const PICKED = INK[0];

export interface Look {
    years: number[];
    /** The color each year holds while there are few. */
    inks: Record<number, number>;
    /** The year picked out when there are many. */
    focus: number;
    /** The first date, as a slot, and how many days. */
    from: number;
    len: number;
    side: 'hi' | 'lo';
}
export const PRESETS: Array<[string, number, number]> = [
    ['All year', 0, 366],
    ['Winter', MSTART[11], 91],
    ['Spring', MSTART[2], 92],
    ['Summer', MSTART[5], 92],
    ['Fall', MSTART[8], 91],
];

// ---- choosing ---------------------------------------------------------------------------------------------------------------------
/** Colors go to years as they are added and stay with them; a color given up by one year is free for the next. */
export function withYears(l: Look, years: number[], focus = l.focus): Look {
    const ys = [...new Set(years)].sort((a, b) => a - b).slice(-MOST);
    const inks: Look['inks'] = {};
    for (const y of ys) if (l.inks[y] !== undefined) inks[y] = l.inks[y];
    if (ys.length <= FEW) for (const y of ys) inks[y] ??= INK.findIndex((_, n) => !Object.values(inks).includes(n));
    return { ...l, years: ys, inks, focus: ys.includes(focus) ? focus : ys[ys.length - 1] };
}
export function toggleYear(l: Look, y: number): Look {
    if (!l.years.includes(y)) return l.years.length < MOST ? withYears(l, [...l.years, y], y) : l;
    return l.years.length > 1
        ? withYears(
              l,
              l.years.filter((v) => v !== y),
          )
        : l;
}
export const withDates = (l: Look, from: number, len: number): Look => ({ ...l, from: (from + 366) % 366, len: Math.max(3, Math.min(366, len)) });
/** The page starts on the current year, or on the last one while the current one is young. */
export function firstLook(t: Town): Look {
    const y = t.days.filter((d) => d.y === t.lastYear).length < 30 ? t.lastYear - 1 : t.lastYear;
    return withYears({ years: [], inks: {}, focus: y, from: 0, len: 366, side: 'hi' }, [y]);
}

// ---- the chosen dates ----------------------------------------------------------------------------------------------------------------
export const wraps = (l: Look) => l.from + l.len > 366;
export const slotAt = (l: Look, k: number) => (l.from + k) % 366;
export const endSlot = (l: Look) => slotAt(l, l.len - 1);
/** The day at place k of the chosen dates, or -1. Dates that cross New Year are named for the year they end in. */
export function dayAt(t: Town, l: Look, y: number, k: number): number {
    const i = indexOf(t, wraps(l) && l.from + k < 366 ? y - 1 : y, slotAt(l, k));
    return i >= 0 && !Number.isNaN(t.hi[i]) && !Number.isNaN(t.lo[i]) ? i : -1;
}
export const yearName = (l: Look, y: number) => (wraps(l) ? `${y - 1}–${String(y).slice(2)}` : `${y}`);
export const yearShort = (l: Look, y: number, wide: boolean) =>
    wraps(l) && !wide ? `’${String(y - 1).slice(2)}–${String(y).slice(2)}` : yearName(l, y);
/** "Summer", "July", "June 10 to July 4", or nothing for the whole year. */
export function rangeName(l: Look): string {
    const p = PRESETS.find(([, from, len]) => from === l.from && len === l.len);
    if (p) return p[0] === 'All year' ? '' : p[0];
    const m = monthOf(l.from);
    return l.from === MSTART[m] && l.len === MLEN[m] ? MONTHS[m] : `${slotDate(written(l, l.from))} to ${slotDate(written(l, endSlot(l)))}`;
}
/** The date to write for a slot: February 28 in place of the 29th when none of the chosen years has one. */
const written = (l: Look, slot: number) => (slot === 59 && !l.years.some((y) => y % 4 === 0) ? 58 : slot);
export const shortDate = (l: Look, slot: number) => slotShort(written(l, slot));

/** A date as people type it: "Jun 1", "June", "6/1", "6/1/2024", "Jun 1, 2024". Null when it is not one. */
export function readDate(text: string): { m: number; d: number | null; y: number | null } | null {
    const v = text.trim().toLowerCase();
    let parts: [number, string | undefined, string | undefined] | null = null;
    const numbers = /^(\d{1,2})[/-](\d{1,2})(?:[/-](\d{2,4}))?$/.exec(v);
    const words = /^([a-z]{3})[a-z]*\.?\s*(\d{1,2})?(?:,?\s+(\d{4}))?$/.exec(v);
    if (numbers) parts = [Number(numbers[1]) - 1, numbers[2], numbers[3]];
    else if (words) parts = [M.findIndex((n) => n.toLowerCase() === words[1]), words[2], words[3]];
    if (!parts) return null;
    const [m, day, year] = parts;
    const d = day === undefined ? null : Number(day);
    if (m < 0 || m > 11 || d === 0 || (d ?? 1) > MLEN[m]) return null;
    return { m, d, y: year ? (Number(year) < 100 ? 2000 : 0) + Number(year) : null };
}
/** The choice after a date is typed into one of the two boxes, or null when it cannot be read. A year typed with it is chosen too. */
export function typeDate(t: Town, l: Look, box: 'from' | 'to', text: string): Look | null {
    const v = readDate(text);
    if (!v) return null;
    const slot = MSTART[v.m] + (v.d ?? (box === 'from' ? 1 : MLEN[v.m])) - 1;
    const from = box === 'from' ? slot : l.from;
    const to = box === 'to' ? slot : endSlot(l);
    const dates = withDates(l, from, ((to - from + 366) % 366) + 1);
    // Dates that cross New Year are named for the year they end in, so a first date in 2022 is the winter of 2023.
    const y = v.y && (box === 'from' && wraps(dates) ? v.y + 1 : v.y);
    return y && t.years.includes(y) ? withYears(dates, [y]) : dates;
}

/** The choice after a drag on the calendar strip, from where it was when the drag began (`l`) and the two slots of the pointer. */
export function dragDates(l: Look, kind: 'a' | 'b' | 'move' | 'new', began: number, now: number): Look {
    const by = Math.round(now - began);
    const last = l.from + l.len;
    if (kind === 'move') return withDates(l, last <= 366 ? Math.max(0, Math.min(366 - l.len, l.from + by)) : l.from + by, l.len);
    if (kind === 'a') {
        const from = Math.max(last > 366 ? last - 366 : 0, Math.min(Math.min(last, 366) - 3, l.from + by));
        return withDates(l, from, last - from);
    }
    if (kind === 'b') {
        const end = Math.max(last > 366 ? 367 : l.from + 3, Math.min(last > 366 ? l.from + 366 : 366, last + by));
        return withDates(l, l.from, end - l.from);
    }
    const a = Math.floor(Math.min(began, now));
    const b = Math.ceil(Math.max(began, now));
    return b - a >= 3 ? withDates(l, a, b - a) : l;
}

// ---- the address: ?city=Barstow&years=2023,2024&from=06-01&to=08-31&show=lows ------------------------------------------------------------
const pad = (n: number) => String(n).padStart(2, '0');
const slotParam = (slot: number) => `${pad(monthOf(slot) + 1)}-${pad(slot - MSTART[monthOf(slot)] + 1)}`;
export function lookFromSearch(t: Town, search: string): Look {
    const q = new URLSearchParams(search);
    let l = firstLook(t);
    const years = (q.get('years') ?? '').split(',').map(Number);
    const kept = years.filter((y) => t.years.includes(y));
    // Links to this page's older form carry `range` and the three newest years whether or not anyone chose them.
    if (kept.length && !q.has('range')) l = withYears(l, kept);
    const [a, b] = [readDate(q.get('from') ?? ''), readDate(q.get('to') ?? '')];
    if (a?.d && b?.d) {
        const from = MSTART[a.m] + a.d - 1;
        l = withDates(l, from, ((MSTART[b.m] + b.d - 1 - from + 366) % 366) + 1);
    }
    return q.get('show') === 'lows' ? { ...l, side: 'lo' } : l;
}
export function lookToSearch(t: Town, l: Look): string {
    const q = new URLSearchParams({ city: t.name });
    const first = firstLook(t);
    if (l.years.join() !== first.years.join()) q.set('years', l.years.join(','));
    if (l.from !== 0 || l.len !== 366) {
        q.set('from', slotParam(l.from));
        q.set('to', slotParam(endSlot(l)));
    }
    if (l.side === 'lo' && l.years.length > 1) q.set('show', 'lows');
    return q.toString().replace(/%2C/g, ',');
}

// ---- figures ---------------------------------------------------------------------------------------------------------------------------
export interface Facts {
    /** For each year, the places in the chosen dates that have a day. */
    days: Record<number, number[]>;
    /** The places every chosen year has. */
    shared: number[];
    /** A chosen year lacks part of the dates, so years are compared on the shared ones. */
    uneven: boolean;
    /** For each year, degrees from usual in these dates; null without days. */
    offs: Record<number, number | null>;
}
export function lookFacts(t: Town, l: Look): Facts {
    const places = Array.from({ length: l.len }, (_, k) => k);
    const days = Object.fromEntries(t.years.map((y) => [y, places.filter((k) => dayAt(t, l, y, k) >= 0)]));
    const shared = l.years.length > 1 ? days[l.years[0]].filter((k) => l.years.every((y) => dayAt(t, l, y, k) >= 0)) : [];
    const uneven = shared.length > 2 && l.years.some((y) => days[y].length < l.len - 1);
    const offs = Object.fromEntries(
        t.years.map((y) => {
            const ks = uneven ? shared.filter((k) => dayAt(t, l, y, k) >= 0) : days[y];
            return [y, ks.length ? mean(ks.map((k) => t.off[dayAt(t, l, y, k)])) : null];
        }),
    );
    return { days, shared, uneven, offs };
}
/** The chosen years that have days in the chosen dates; when none has, the newest year that does. */
export function settle(t: Town, l: Look): Look {
    const has = (y: number) => Array.from({ length: l.len }, (_, k) => k).some((k) => dayAt(t, l, y, k) >= 0);
    const keep = l.years.filter(has);
    if (keep.length === l.years.length) return l;
    return withYears(l, keep.length ? keep : [[...t.years].reverse().find(has) ?? t.lastYear]);
}

export const sharedName = (l: Look, f: Facts) => `${slotDate(slotAt(l, f.shared[0]))} to ${slotDate(slotAt(l, f.shared[f.shared.length - 1]))}`;

/** The sentence above the chart. */
export function lookWords(t: Town, l: Look, f: Facts): string {
    const name = rangeName(l);
    const off = (y: number, ks: number[]) => mean(ks.map((k) => t.off[dayAt(t, l, y, k)]));
    if (l.years.length === 1) {
        const y = l.years[0];
        const ks = f.days[y];
        const title = !name ? `${y}` : / to |\d/.test(name) ? `${name}, ${yearName(l, y)}` : `${name} ${yearName(l, y)}`;
        const end = ks[ks.length - 1];
        const until = ks.length < l.len - 1 && end < l.len - 1 ? `, up to ${slotDate(slotAt(l, end))}` : '';
        const v = off(y, ks);
        const how = Math.abs(v) < 0.25 ? 'close to usual' : `${Math.abs(v).toFixed(1)}° ${v > 0 ? 'warmer' : 'cooler'} than usual`;
        // The other years are ranked on the same dates.
        const pool = t.years
            .map((o) => ({ o, ks: ks.filter((k) => dayAt(t, l, o, k) >= 0) }))
            .filter((p) => p.ks.length >= ks.length * 0.95)
            .map((p) => ({ o: p.o, v: off(p.o, p.ks) }))
            .sort((a, b) => b.v - a.v);
        const place = pool.findIndex((p) => p.o === y);
        const rank =
            pool.length < 5 || (place > 0 && place < pool.length - 1)
                ? ''
                : `, the ${place ? 'coolest' : 'warmest'} of the ${pool.length} years here`;
        const state = (s: number) => ks.filter((k) => t.state[dayAt(t, l, y, k)] === s).length;
        const [warm, cool] = [state(1), state(-1)];
        const odd =
            warm || cool
                ? `${warm ? plural(warm, 'day was', 'days were') : 'No day was'} unusually warm and ${cool ? plural(cool, 'day', 'days') : 'none'} unusually cool.`
                : 'No day was unusually warm or cool.';
        return `**${title}${until}: ${how}**${rank}. ${odd}`;
    }
    if (f.shared.length < 3) return '**These years have no dates in common yet.** Choose other dates to compare them.';
    const order = l.years.map((y) => ({ y, v: off(y, f.shared) })).sort((a, b) => b.v - a.v);
    const many = order.length > 2;
    const beside = (v: number) => (Math.abs(v) < 0.25 ? 'close to usual' : `${Math.abs(v).toFixed(1)}° ${v > 0 ? 'above' : 'below'} usual`);
    const season = name !== '' && !/\d/.test(name);
    const call = (y: number) => (season ? `${name} ${yearName(l, y)}` : yearName(l, y));
    const low = order[order.length - 1];
    const dates = !f.uneven
        ? ''
        : f.shared[0] === 0
          ? ` Years are compared up to ${slotDate(slotAt(l, f.shared[f.shared.length - 1]))}, the last day they share.`
          : ` Years are compared from ${sharedName(l, f)}, the dates they share.`;
    return `**${call(order[0].y)} was the ${many ? 'warmest' : 'warmer'} of the ${count(order.length)}${name && !season ? ` for ${name}` : ''}, ${beside(order[0].v)}.** ${call(low.y)} was ${many ? 'the coolest, ' : ''}${beside(low.v)}.${dates}`;
}

/** The figures side by side when years are compared. On a phone many years leave room for the highs or the lows only. */
export function compareTable(t: Town, l: Look, f: Facts, wide: boolean): { heads: string[]; rows: Array<Array<string | number>> } {
    const of = (y: number) => (f.uneven ? f.shared : f.days[y]).map((k) => dayAt(t, l, y, k));
    const all = l.years.flatMap(of);
    type Column = { head: string; side?: 'hi' | 'lo'; v: (a: number[]) => string | number };
    const cols: Column[] = [
        { head: 'Average high', side: 'hi', v: (a) => deg(mean(a.map((i) => t.hi[i]))) },
        { head: 'Average low', side: 'lo', v: (a) => deg(mean(a.map((i) => t.lo[i]))) },
        { head: 'Hottest', side: 'hi', v: (a) => deg(Math.max(...a.map((i) => t.hi[i]))) },
        { head: 'Coldest', side: 'lo', v: (a) => deg(Math.min(...a.map((i) => t.lo[i]))) },
    ];
    if (all.some((i) => t.hi[i] >= 100)) cols.push({ head: 'Days at 100°', side: 'hi', v: (a) => a.filter((i) => t.hi[i] >= 100).length });
    if (all.some((i) => t.lo[i] <= 32)) cols.push({ head: 'Freezing nights', side: 'lo', v: (a) => a.filter((i) => t.lo[i] <= 32).length });
    cols.push({ head: 'Rain, inches', v: (a) => inches(sum(a.map((i) => t.rain[i] || 0))) });
    const shown = cols.filter((c) => wide || l.years.length <= FEW || !c.side || c.side === l.side);
    return { heads: shown.map((c) => c.head), rows: l.years.map((y) => shown.map((c) => c.v(of(y)))) };
}

/** One year's days, or its months when the dates are longer than two months. */
export function yearTable(t: Town, l: Look, f: Facts): { heads: string[]; rows: Array<Array<string | number>> } {
    const y = l.years[0];
    const ds = f.days[y].map((k) => t.days[dayAt(t, l, y, k)]);
    if (l.len <= 62) {
        return {
            heads: ['Day', 'High', 'Low', 'Usual high', 'Usual low', 'Rain, in', 'Gust, mph'],
            rows: ds.map((d) => [
                `${M[d.m]} ${d.d}`,
                deg(t.hi[d.i]),
                deg(t.lo[d.i]),
                deg(t.uHi[d.slot]),
                deg(t.uLo[d.slot]),
                inches(t.rain[d.i] || 0),
                Number.isNaN(t.gust[d.i]) ? '–' : Math.round(t.gust[d.i]),
            ]),
        };
    }
    return {
        heads: ['Month', 'Average high', 'Average low', 'Against usual', 'Warm days', 'Cool days'],
        rows: [...new Set(ds.map((d) => d.m))].map((m) => {
            const a = ds.filter((d) => d.m === m).map((d) => d.i);
            return [
                M[m],
                deg(mean(a.map((i) => t.hi[i]))),
                deg(mean(a.map((i) => t.lo[i]))),
                signed(mean(a.map((i) => t.off[i]))),
                a.filter((i) => t.state[i] > 0).length,
                a.filter((i) => t.state[i] < 0).length,
            ];
        }),
    };
}
