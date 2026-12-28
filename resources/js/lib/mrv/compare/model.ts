/**
 * Compare Towns: two to four of the 36 towns side by side. This file has the choices the page keeps in its address and the
 * figures about the difference between towns. What is usual comes from Weather by Town (../town/days.ts) and the yearly figures
 * from the server's summary that the Overview uses (../valley/model.ts), so the three pages agree.
 */
import { CATEGORICAL } from '../chart-theme';
import { known, mean, perYear, quantile, sum, type Town } from '../town/days';
import type { ValleyTown } from '../valley/model';

export const MIN_TOWNS = 2;
export const MAX_TOWNS = 4;
/** A town on the desert floor and one in the mountains: what the page shows before anything is chosen. */
export const DEFAULT_TOWNS = ['Victorville', 'Big Bear City'];
/** The first four series colors tell each other apart in every pair, also with color blindness (dataviz validator). */
export const INKS = CATEGORICAL.slice(0, MAX_TOWNS);
/** Four comparisons to start from. */
export const STARTS: Array<[string, string[]]> = [
    ['Desert and mountain', ['Victorville', 'Big Bear City']],
    ['Both sides of the pass', ['Victorville', 'Redlands']],
    ['Two high deserts', ['Lancaster', 'Joshua Tree']],
    ['Up the mountain', ['Fontana', 'Crestline', 'Big Bear City']],
];

// ---- the choices ------------------------------------------------------------------------------------------------------------------
/** The towns by place. A town keeps its place, and so its color, while others come and go; an empty place is null. */
export type Slots = Array<string | null>;
export type YearMeasure = 'high' | 'low' | 'rain' | 'windy';
export type Range = '30' | '90' | '365';
export const RANGES: Array<[Range, string, number]> = [
    ['30', 'A month', 30],
    ['90', 'Three months', 91],
    ['365', 'A year', 365],
];
export const lengthOf = (r: Range) => (RANGES.find(([k]) => k === r) as (typeof RANGES)[number])[2];

export interface Choices {
    slots: Slots;
    /** What "Through the year" shows. */
    measure: YearMeasure;
    /** Look back: highs or lows, how long, and the last date (null for the newest there is). */
    side: 'high' | 'low';
    range: Range;
    to: string | null;
}

export const chosen = (slots: Slots): string[] => slots.filter((s): s is string => s !== null);
const inPlaces = (names: string[]): Slots => Array.from({ length: MAX_TOWNS }, (_, i) => names[i] ?? null);

/** The page's choices from its address. Unknown, repeated and surplus names are dropped; fewer than two are filled up. */
export function choicesFrom(search: string, names: string[]): Choices {
    const params = new URLSearchParams(search);
    const found: string[] = [];
    for (const w of (params.get('cities') ?? '').split(',').map((s) => s.trim().toLowerCase())) {
        const name = names.find((n) => n.toLowerCase() === w);
        if (name && !found.includes(name) && found.length < MAX_TOWNS) found.push(name);
    }
    for (const name of [...DEFAULT_TOWNS, ...names]) {
        if (found.length >= MIN_TOWNS) break;
        if (names.includes(name) && !found.includes(name)) found.push(name);
    }
    const measure = params.get('measure');
    const to = params.get('to');

    return {
        slots: inPlaces(found),
        measure: measure === 'low' || measure === 'rain' || measure === 'windy' ? measure : 'high',
        side: params.get('days') === 'low' ? 'low' : 'high',
        range: RANGES.find(([k]) => k === params.get('range'))?.[0] ?? '90',
        to: to && /^\d{4}-\d{2}-\d{2}$/.test(to) && !Number.isNaN(Date.parse(`${to}T00:00:00Z`)) ? to : null,
    };
}
export function searchOf(c: Choices): string {
    const parts = [`cities=${chosen(c.slots).map(encodeURIComponent).join(',')}`];
    if (c.measure !== 'high') parts.push(`measure=${c.measure}`);
    if (c.side !== 'high') parts.push(`days=${c.side}`);
    if (c.range !== '90') parts.push(`range=${c.range}`);
    if (c.to) parts.push(`to=${c.to}`);

    return parts.join('&');
}
/** Puts a town in a place. A town already chosen elsewhere is refused. */
export const setSlot = (slots: Slots, index: number, name: string): Slots =>
    slots.includes(name) ? slots : slots.map((s, i) => (i === index ? name : s));
/** Adds a town in the first empty place; nothing changes when all are taken. */
export const addTown = (slots: Slots, name: string): Slots => setSlot(slots, slots.indexOf(null), name);
/** Empties a place, as long as two towns remain to compare. */
export const removeSlot = (slots: Slots, index: number): Slots =>
    chosen(slots).length > MIN_TOWNS ? slots.map((s, i) => (i === index ? null : s)) : slots;
export const startWith = (names: string[]): Slots => inPlaces(names);

/** A chosen town with its color. */
export type Placed = ValleyTown & { slot: number; ink: string };
export const placed = (slots: Slots, towns: ValleyTown[]): Placed[] =>
    slots.flatMap((name, slot) => {
        const t = towns.find((q) => q.name === name);
        return t ? [{ ...t, slot, ink: INKS[slot] }] : [];
    });
/** A chosen town with its days since 2017. */
export type Side = Placed & { town: Town };

// ---- in an average year -------------------------------------------------------------------------------------------------------------
export interface Scale {
    name: string;
    /** NaN where it is not known. */
    get: (t: ValleyTown) => number;
    show: (v: number) => string;
    /** Between the figures under the line. */
    step: number;
    /** The line starts at zero, or at a round figure below the lowest town. */
    zero: boolean;
    /** For the sentence: "more freezing nights". */
    more?: [string, string];
}
const degrees = (v: number) => `${Math.round(v)}°`;
const whole = (v: number) => String(Math.round(v));
export const SCALES: Scale[] = [
    { name: 'Usual high in July', get: (t) => t.hi[6], show: degrees, step: 10, zero: false },
    { name: 'Usual low in January', get: (t) => t.lo[0], show: degrees, step: 10, zero: false },
    {
        name: 'Days a year at 100° or hotter',
        get: (t) => t.hot,
        show: whole,
        step: 20,
        zero: true,
        more: ['more day at 100° or hotter', 'more days at 100° or hotter'],
    },
    {
        name: 'Nights a year at freezing or below',
        get: (t) => t.cold,
        show: whole,
        step: 40,
        zero: true,
        more: ['more freezing night', 'more freezing nights'],
    },
    { name: 'Inches of rain and melted snow a year', get: (t) => t.inches, show: (v) => v.toFixed(1), step: 5, zero: true },
    {
        name: 'Days a year with gusts of 40 mph or more',
        get: (t) => t.windy,
        show: whole,
        step: 20,
        zero: true,
        more: ['more day with gusts of 40 mph or more', 'more days with gusts of 40 mph or more'],
    },
    { name: 'Clear or mostly clear days a year', get: (t) => t.clear ?? NaN, show: whole, step: 20, zero: false },
];
/** The two ends of a scale's line. */
export function endsOf(s: Scale, towns: ValleyTown[]): [number, number] {
    const all = towns.map(s.get).filter(known);
    const half = s.step / 2;

    const from = s.zero ? 0 : Math.floor(Math.min(...all) / half) * half;

    return [from, Math.max(from + half, Math.ceil(Math.max(...all) / half) * half)];
}
/** Labels along a line: `x` is the mark and `w` the label's width. Labels that would touch step aside; without room they stack. */
export function layLabels(marks: Array<{ x: number; w: number }>, width: number): Array<{ left: number; row: number }> {
    const order = marks.map((_, i) => i).sort((a, b) => marks[a].x - marks[b].x);
    const inside = (l: number, w: number) => Math.max(0, Math.min(width - w, l));
    const left = marks.map((m) => inside(m.x - m.w / 2, m.w));
    for (let turn = 0; turn < 60; turn++) {
        for (let k = 0; k + 1 < order.length; k++) {
            const [i, j] = [order[k], order[k + 1]];
            const over = left[i] + marks[i].w + 8 - left[j];
            if (over > 0) {
                left[i] = inside(left[i] - over / 2, marks[i].w);
                left[j] = inside(left[j] + over / 2, marks[j].w);
            }
        }
    }
    const touching = order.some((i, k) => k + 1 < order.length && left[i] + marks[i].w + 7 > left[order[k + 1]]);
    const far = marks.some((m, i) => m.x < left[i] - 12 || m.x > left[i] + m.w + 12);
    if (!touching && !far) return left.map((l) => ({ left: l, row: 0 }));

    const out: Array<{ left: number; row: number }> = [];
    const done: number[] = [];
    for (const i of order) {
        const l = inside(marks[i].x - marks[i].w / 2, marks[i].w);
        let row = 0;
        while (done.some((j) => out[j].row === row && l < out[j].left + marks[j].w + 8 && out[j].left < l + marks[i].w + 8)) row++;
        out[i] = { left: l, row };
        done.push(i);
    }

    return out;
}
/** Pairs that the weather model gives the same rain and wind, because they share one point of it. */
export function twins(who: ValleyTown[]): Array<[string, string]> {
    const same = (a: number[], b: number[]) => a.every((v, i) => v === b[i]);

    return who.flatMap((a, i) =>
        who
            .slice(i + 1)
            .filter((b) => a.inches === b.inches && a.windy === b.windy && same(a.rain, b.rain) && same(a.gust, b.gust))
            .map((b): [string, string] => [a.name, b.name]),
    );
}

// ---- through the year ---------------------------------------------------------------------------------------------------------------
/** The usual high or low of each date, or the rain or windy days of each month. */
export function yearValues(t: Town, m: YearMeasure): number[] {
    if (m === 'high') return t.uHi;
    if (m === 'low') return t.uLo;

    return m === 'rain' ? t.wet.by : perYear(t, (i) => t.gust[i] >= 30).by;
}
export interface Gap {
    /** The date or the month. */
    i: number;
    d: number;
    /** Places in the list of towns: the one with the most, and the one with the least. */
    up: number;
    down: number;
}
export const gapsOf = (values: number[][]): Gap[] =>
    values[0].map((_, i) => {
        const at = values.map((v) => v[i]);
        const [hi, lo] = [Math.max(...at), Math.min(...at)];

        return { i, d: hi - lo, up: at.indexOf(hi), down: at.indexOf(lo) };
    });
export const widest = (g: Gap[]) => g.reduce((a, b) => (b.d > a.d ? b : a));
export const narrowest = (g: Gap[]) => g.reduce((a, b) => (b.d < a.d ? b : a));

// ---- the same warmth at another time of year ------------------------------------------------------------------------------------------
/** Stretches of dates when a usual high is within a degree of a value; stretches less than three weeks apart count as one. A
 * stretch over the turn of the year starts before 0. */
export function warmAs(uHi: number[], v: number): Array<[number, number]> {
    const on = uHi.map((u) => Math.abs(u - v) <= 1);
    if (!on.some(Boolean)) return [];
    if (on.every(Boolean)) return [[0, 365]];
    const out: Array<[number, number]> = [];
    const before = on.findIndex((x, i) => !x && on[(i + 1) % 366]);
    for (let k = 1; k <= 366; k++) {
        const i = before + k;
        if (!on[i % 366]) continue;
        const z = out[out.length - 1];
        if (z && i - z[1] < 21) z[1] = i;
        else out.push([i, i]);
    }
    if (out.length > 1 && out[0][0] + 366 - out[out.length - 1][1] < 21) {
        const [from] = out.pop() as [number, number];
        out[0] = [from - 366, out[0][1]];
    }

    // The search starts at the first stretch of the year, so a stretch can end after December 31; it is written as starting before 0.
    return out.map(([a, b]): [number, number] => (b > 365 ? [a - 366, b - 366] : [a, b])).sort((a, b) => a[0] - b[0]);
}

// ---- how often they differ ------------------------------------------------------------------------------------------------------------
export interface Apart {
    /** The second town's high less the first's: the middle, and the range of 8 days in 10. */
    middle: number;
    low: number;
    high: number;
    /** Days a year on which each has the higher high. */
    first: number;
    second: number;
    /** The bars: days a year from `from` up to `from + size`; the last at each end holds what lies beyond. */
    size: number;
    from: number;
    bars: number[];
    /** Days a year with a tenth of an inch or more: only in the first, in both, only in the second. */
    wet: [number, number, number];
}
export const WET = 0.1;
export function apartOf(a: Town, b: Town): Apart {
    const last = Math.min(a.lastYear, b.lastYear);
    const n = last - a.firstYear;
    const days = a.days.filter((d) => d.y < last && d.i < b.days.length).map((d) => d.i);
    const gaps = days.filter((i) => known(a.hi[i]) && known(b.hi[i])).map((i) => b.hi[i] - a.hi[i]);
    const at = (q: number) => quantile(gaps, q);
    const [least, most] = [at(0.001), at(0.999)];
    const size = most - least < 10 ? 0.5 : most - least < 20 ? 1 : 2;
    const from = Math.floor(Math.min(least, -2) / size) * size;
    const to = Math.ceil(Math.max(most, 2) / size) * size;
    const bars = Array<number>(Math.round((to - from) / size)).fill(0);
    for (const v of gaps) bars[Math.max(0, Math.min(bars.length - 1, Math.floor((v - from) / size)))] += 1 / n;
    const wet: [number, number, number] = [0, 0, 0];
    for (const i of days) {
        const [p, q] = [a.rain[i] >= WET, b.rain[i] >= WET];
        if (p || q) wet[p && q ? 1 : p ? 0 : 2] += 1 / n;
    }

    return {
        middle: at(0.5),
        low: at(0.1),
        high: at(0.9),
        first: gaps.filter((v) => v < 0).length / n,
        second: gaps.filter((v) => v > 0).length / n,
        size,
        from,
        bars,
        wet: wet.map(Math.round) as [number, number, number],
    };
}

// ---- look back --------------------------------------------------------------------------------------------------------------------------
/** The days all the towns have, by day number from January 1, 2017. */
export const daysOf = (sides: Side[]) => Math.min(...sides.map((s) => s.town.days.length));
export interface Window {
    at: number;
    len: number;
}
const T0 = Date.UTC(2017, 0, 1);
/** The dates chosen, kept inside the days there are. */
export function windowOf(c: Pick<Choices, 'range' | 'to'>, days: number): Window {
    const len = Math.min(lengthOf(c.range), days);
    const end = c.to ? Math.round((Date.parse(`${c.to}T00:00:00Z`) - T0) / 864e5) + 1 : days;

    return { at: Math.max(0, Math.min(days - len, end - len)), len };
}
/** The last date of a window, for the address; null when it is the newest there is. */
export const endOf = (w: Window, days: number) =>
    w.at + w.len >= days ? null : new Date(T0 + (w.at + w.len - 1) * 864e5).toISOString().slice(0, 10);
export const spanDays = (w: Window) => Array.from({ length: w.len }, (_, k) => w.at + k);
/** Seven-day averages, with a break where more than half of the days are missing. */
export const sevenDays = (v: number[], i: number, days: number) => {
    const near = v.slice(Math.max(0, i - 3), Math.min(days, i + 4)).filter(known);

    return near.length > 3 ? mean(near) : NaN;
};
export interface Tally {
    hi: number;
    lo: number;
    rain: number;
    gust: number;
}
export function tally(t: Town, w: Window): Tally {
    const of = (v: number[]) =>
        spanDays(w)
            .map((i) => v[i])
            .filter(known);
    const [hi, lo, gust] = [of(t.hi), of(t.lo), of(t.gust)];

    return { hi: hi.length ? mean(hi) : NaN, lo: lo.length ? mean(lo) : NaN, rain: sum(of(t.rain)), gust: gust.length ? Math.max(...gust) : NaN };
}
