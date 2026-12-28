/**
 * The charts of Weather by Town, drawn into the box they are given: each call replaces what was there. The rules behind the figures
 * are in days.ts, now.ts and look.ts.
 */
import {
    around,
    dayLines,
    deg,
    fromOct,
    inches,
    indexOf,
    known,
    longDate,
    M,
    marks,
    mean,
    MONTHS,
    MSTART,
    peak,
    perYear,
    plural,
    quantile,
    seasonDays,
    seasonShort,
    slotShort,
    sum,
    type Day,
    type PerYear,
    type Town,
} from './days';
import { dayAt, FEW, INK, PICKED, SHADES, slotAt, wraps, yearName, yearShort, type Facts, type Look } from './look';
import { dayName, isoDay, weekday, type CalendarDay, type ForecastDay } from './now';
import { C, cap, el, gridLines, hideTip, hit, KEYS, mix, onKeys, onScreen, showTip, stack, steps, svgIn, track, wideText, type At } from './svg';

const freezing = (s: SVGElement, from: number, to: number, y: number) =>
    el(s, 'line', { x1: from, x2: to, y1: y, y2: y, stroke: C.soft, 'stroke-width': 1.5, 'stroke-dasharray': '6 4', opacity: 0.7 });

// ---- this week -----------------------------------------------------------------------------------------------------------------------------
export function drawWeek(host: HTMLElement, t: Town, days: ForecastDay[], today: CalendarDay) {
    const wide = wideText();
    const { s, w, h } = svgIn(host, wide ? 356 : 340, 'The forecast high and low of each day beside what is usual');
    const [L, top, base] = [36, 26, 220];
    const bw = (w - L) / days.length;
    const usual = days.map((f) => ({ hi: t.uHi[f.slot], lo: t.uLo[f.slot] }));
    const lows = days.flatMap((f) => (f.lo === null ? [] : [f.lo]));
    const max = Math.ceil((Math.max(...days.map((f) => f.hi), ...usual.map((u) => u.hi)) + 3) / 10) * 10;
    const min = Math.floor((Math.min(...days.map((f) => f.hi), ...lows, ...usual.map((u) => u.lo)) - 3) / 10) * 10;
    const y = (v: number) => top + ((max - v) / (max - min)) * (base - top);
    const cx = (k: number) => L + bw * (k + 0.5);
    gridLines(s, L, w, y, steps(min, max, max - min > 50 ? 20 : 10), (v) => `${v}°`);
    const xs = [L, ...days.map((_, k) => cx(k)), w];
    const line = (side: 'hi' | 'lo') => xs.map((x, k) => `${x},${y(usual[Math.max(0, Math.min(days.length - 1, k - 1))][side])}`);
    el(s, 'polygon', { points: [...line('hi'), ...line('lo').reverse()].join(' '), fill: C.band });
    if (min < 32 && max > 32) freezing(s, L, w, y(32));
    [1, 2, 3].forEach((n) => el(s, 'line', { x1: 0, x2: w, y1: base + 17 + n * 25, y2: base + 17 + n * 25, stroke: C.grid }));
    if (!wide) ['High', 'Rain', 'Gusts'].forEach((l, n) => el(s, 'text', { x: 0, y: base + 59 + n * 25 }, l));
    days.forEach((f, k) => {
        const u = usual[k];
        // Without a low (today, once the morning is past) the day is judged by its high.
        const mid = f.lo === null ? f.hi - (u.hi - u.lo) / 2 : (f.hi + f.lo) / 2;
        const color = mid > t.p90[f.slot] ? C.warm : mid < t.p10[f.slot] ? C.cool : C.calm;
        el(s, 'rect', { x: cx(k) - 10, y: y(f.hi), width: 20, height: f.lo === null ? 8 : Math.max(3, y(f.lo) - y(f.hi)), rx: 4, fill: color });
        el(s, 'text', { x: cx(k), y: y(f.hi) - 7, 'text-anchor': 'middle', class: 'strong halo' }, deg(f.hi));
        if (f.lo !== null) el(s, 'text', { x: cx(k), y: y(f.lo) + 16, 'text-anchor': 'middle', class: 'halo' }, deg(f.lo));
        const diff = f.hi - Math.round(u.hi);
        const beside = !wide
            ? `${diff > 0 ? '+' : diff < 0 ? '−' : ''}${Math.abs(diff)}°`
            : Math.abs(diff) < 3
              ? 'about usual'
              : `${Math.abs(diff)}° ${diff > 0 ? 'above' : 'below'} usual`;
        const rows: Array<[string, boolean]> = [
            [isoDay(f) === isoDay(today) ? 'Today' : weekday(f).slice(0, 3), true],
            [beside, false],
            [wide ? `Rain ${f.rain}%` : `${f.rain}%`, f.rain >= 30],
            [f.gust ? (wide ? `Gusts ${f.gust} mph` : String(f.gust)) : '–', f.gust >= 40],
        ];
        rows.forEach(([v, strong], n) =>
            el(s, 'text', { x: cx(k), y: base + 34 + n * 25, 'text-anchor': 'middle', class: strong ? 'strong' : '' }, v),
        );
        hit(s, { x: L + bw * k, y: 0, width: bw, height: h }, `${weekday(f)}, ${dayName(f)}`, [
            f.lo === null ? `High ${deg(f.hi)}` : `${deg(f.hi)} and ${deg(f.lo)}`,
            `Usual: ${deg(u.hi)} and ${deg(u.lo)}`,
            f.short,
            `Chance of rain ${f.rain}%${f.gust ? `, gusts to ${f.gust} mph` : ''}`,
        ]);
    });
}

// ---- around a date ---------------------------------------------------------------------------------------------------------------------------
export const KINDS = [
    { name: 'Cold', range: 'under 50°', test: (v: number) => v < 50, color: '#2A6FB0' },
    { name: 'Cool', range: '50 to 64°', test: (v: number) => v >= 50 && v < 65, color: '#8DB9DE' },
    { name: 'Mild', range: '65 to 84°', test: (v: number) => v >= 65 && v < 85, color: '#D8CDB6' },
    { name: 'Hot', range: '85 to 99°', test: (v: number) => v >= 85 && v < 100, color: '#E59A72' },
    { name: 'Very hot', range: '100° and up', test: (v: number) => v >= 100, color: '#A8431F' },
];
const kindColor = (v: number) => (KINDS.find((k) => k.test(v)) ?? KINDS[2]).color;

/** One dot for each day around a date, stacked by how warm it got. */
export function drawSpread(host: HTMLElement, t: Town, slot: number) {
    const near = around(t, slot).sort((a, b) => t.hi[a] - t.hi[b]);
    const his = near.map((i) => t.hi[i]);
    const { s, w } = svgIn(host, 236, `How warm it got on ${near.length} days around this date`);
    const base = 206;
    const lo = Math.floor(his[0] / 5) * 5;
    const bins = Math.max(1, Math.ceil((his[his.length - 1] + 0.1 - lo) / 5));
    const bw = w / bins;
    const groups = Array.from({ length: bins }, (): number[] => []);
    near.forEach((i) => groups[Math.min(bins - 1, Math.floor((t.hi[i] - lo) / 5))].push(i));
    const most = Math.max(...groups.map((g) => g.length));
    let size = 13;
    let per = 1;
    do {
        size -= 0.5;
        per = Math.max(1, Math.floor((bw - 5) / size));
    } while (size > 4 && Math.ceil(most / per) * size > base - 14);
    el(s, 'line', { x1: 0, x2: w, y1: base, y2: base, stroke: C.grid });
    const dots = groups.flatMap((g, k) =>
        g.map((i, q) => {
            const x = bw * k + bw / 2 + ((q % per) - (per - 1) / 2) * size;
            const y = base - size / 2 - 2 - Math.floor(q / per) * size;
            return { i, x, y, e: el(s, 'circle', { cx: x, cy: y, r: size / 2 - 0.9, fill: kindColor(t.hi[i]), 'stroke-width': 2 }) };
        }),
    );
    for (let k = 0; k <= bins; k += bw < 34 ? 2 : 1)
        el(s, 'text', { x: Math.max(12, Math.min(w - 12, bw * k)), y: base + 20, 'text-anchor': 'middle' }, `${lo + 5 * k}°`);
    track(s, (p) => {
        const on = p && dots.reduce((a, c) => (Math.hypot(c.x - p.x, c.y - p.y) < Math.hypot(a.x - p.x, a.y - p.y) ? c : a));
        dots.forEach((d) => d.e.setAttribute('stroke', d === on ? C.ink : 'none'));
        if (p && on) showTip(p.at, longDate(t.days[on.i]), dayLines(t, t.days[on.i]));
    });
}

/** The dates that come next, from a date on: the middle year's, with a line from the earliest year to the latest. */
export function drawNext(host: HTMLElement, t: Town, slot: number, month: number) {
    const rows = marks(t)
        .map((r) => ({ ...r, at: (r.mid - slot + 366) % 366 }))
        .sort((a, b) => a.at - b.at);
    const wide = wideText();
    const row = wide ? 40 : 56;
    const { s, w, h } = svgIn(host, 30 + rows.length * row, rows.map((r) => `${r.label}: around ${slotShort(r.mid)}`).join('. '));
    const [L, R] = [wide ? 218 : 4, 12];
    const x = (v: number) => L + (v / 366) * (w - L - R);
    for (let k = 1; k <= 12; k++) {
        const m = (month + k) % 12;
        const v = (MSTART[m] - slot + 366) % 366;
        el(s, 'line', { x1: x(v), x2: x(v), y1: 22, y2: h, stroke: C.grid });
        if (v < 350) el(s, 'text', { x: x(v) + 3, y: 14 }, wide ? M[m] : M[m][0]);
    }
    rows.forEach((r, k) => {
        const y = 30 + row * k + (wide ? 20 : 38);
        const color = C[r.tone];
        el(s, 'text', { x: wide ? 0 : L, y: wide ? y + 4 : y - 16, class: 'strong halo' }, wide ? r.label : `${r.label}, around ${slotShort(r.mid)}`);
        const [a, b] = [Math.max(0, r.at - (r.mid - r.first)), Math.min(366, r.at + (r.last - r.mid))];
        el(s, 'line', { x1: x(a), x2: x(b), y1: y, y2: y, stroke: color, 'stroke-width': 6, 'stroke-linecap': 'round', opacity: 0.32 });
        el(s, 'circle', { cx: x(r.at), cy: y, r: 6.5, fill: color, stroke: C.card, 'stroke-width': 2 });
        if (wide) {
            const left = x(b) + 12 > w - 100;
            el(
                s,
                'text',
                { x: left ? x(a) - 12 : x(b) + 12, y: y + 4, 'text-anchor': left ? 'end' : 'start', class: 'halo' },
                `around ${slotShort(r.mid)}`,
            );
        }
        hit(s, { x: 0, y: y - row / 2, width: w, height: row }, r.label, [
            `Around ${slotShort(r.mid)}`,
            `Earliest ${slotShort(r.first)}, latest ${slotShort(r.last)}`,
            `Seen in ${r.years} of ${t.full.length} years`,
        ]);
    });
}

// ---- look back ---------------------------------------------------------------------------------------------------------------------------------
/** Light to dark by age, on a scale that does not move while years are added. */
export function shade(t: Town, y: number): string {
    const p = ((y - t.firstYear) / Math.max(1, t.lastYear - t.firstYear)) * 2;
    return p < 1 ? mix(SHADES[0], SHADES[1], p) : mix(SHADES[1], SHADES[2], p - 1);
}
/** The color of a chosen year's line, card and swatch. */
export function yearColor(t: Town, l: Look, y: number, marked: number): string {
    if (l.years.length === 1) return C.ink;
    if (l.years.length <= FEW) return INK[l.inks[y]];
    return y === marked ? PICKED : shade(t, y);
}
export interface LookDrawing {
    weekly: boolean;
    smoothed: boolean;
    cold: boolean;
    /** Picks one line out when there are many. */
    mark: (y: number) => void;
}

export function drawLook(host: HTMLElement, t: Town, l: Look, f: Facts, onMark: (y: number | null, keep: boolean) => void): LookDrawing {
    const many = l.years.length > 1;
    const lots = l.years.length > FEW;
    const wide = wideText();
    const { s, w, h } = svgIn(host, wide ? 400 : 310);
    const L = 38;
    const R = many ? (wide ? 62 : wraps(l) ? 50 : 42) : 8;
    const [top, bottom] = [22, 28];
    const step = (w - L - R) / l.len;
    const x = (k: number) => L + k * step;
    const mid = (k: number) => x(k) + step / 2;
    const side = l.side === 'hi' ? t.hi : t.lo;
    const usual = l.side === 'hi' ? t.uHi : t.uLo;
    const places = Array.from({ length: l.len }, (_, k) => k);

    // The scale covers every year in these dates, so it holds still while years are added and taken off.
    let [max, min] = [-99, 199];
    for (const y of t.years) {
        for (const k of f.days[y]) {
            const i = dayAt(t, l, y, k);
            max = Math.max(max, many ? side[i] : t.hi[i]);
            min = Math.min(min, many ? side[i] : t.lo[i]);
        }
    }
    max = Math.ceil((max + 2) / 10) * 10;
    min = Math.floor((min - 2) / 10) * 10;
    const y0 = (v: number) => top + ((max - v) / (max - min)) * (h - top - bottom);
    const tick = max - min > 60 ? 20 : 10;
    gridLines(s, L, w - R, y0, steps(Math.ceil(min / tick) * tick, max, tick), (v) => `${v}°`);

    // Dates along the foot: months, or days when there is room for them.
    if (l.len > 45) {
        for (const k of places) {
            const slot = slotAt(l, k);
            const m = MSTART.indexOf(slot) >= 0 ? MSTART.indexOf(slot) : MSTART.findIndex((v) => v > slot) - 1;
            if (k && slot !== MSTART[m]) continue;
            if (k) el(s, 'line', { x1: x(k), x2: x(k), y1: top, y2: h - bottom, stroke: C.grid });
            const long = wide || l.len < 200;
            const room = Math.min(l.len - k, MSTART[m + 1] - slot) * step;
            if (room > (long ? 24 : 12)) el(s, 'text', { x: x(k) + room / 2, y: h - 8, 'text-anchor': 'middle' }, long ? M[m] : M[m][0]);
        }
    } else {
        const every = step > 22 ? 1 : step > 13 ? 2 : 5;
        for (const k of places) {
            const [name, day] = slotShort(slotAt(l, k)).split(' ');
            const d = Number(day);
            const left = MSTART[M.indexOf(name) + 1] - slotAt(l, k);
            if (k === 0 || d === 1) el(s, 'text', { x: mid(k), y: h - 8, 'text-anchor': k ? 'middle' : 'start', class: 'strong' }, `${name} ${d}`);
            else if (d % every === 0 && k * step > 48 && left * step > 26) el(s, 'text', { x: mid(k), y: h - 8, 'text-anchor': 'middle' }, d);
        }
    }
    const cold = min < 32 && max > 32 && (!many || l.side === 'lo');
    const path = (a: Array<number | null>) => {
        let p = '';
        let up = true;
        a.forEach((v, k) => {
            if (v !== null) p += `${up ? 'M' : 'L'}${mid(k).toFixed(1)},${y0(v).toFixed(1)}`;
            up = v === null;
        });
        return p;
    };

    const weekly = !many && step < 2;
    const smoothed = many && l.len > (lots ? 45 : 120);
    const lines: Record<
        number,
        { g: SVGGElement; halo: SVGPathElement; line: SVGPathElement; v: Array<number | null>; dot?: SVGCircleElement; label?: SVGTextElement }
    > = {};

    if (!many) {
        const y = l.years[0];
        const mine = f.days[y].map((k) => ({ k, i: dayAt(t, l, y, k) }));
        const edge = (a: number[]) => [
            `${x(0)},${y0(a[slotAt(l, 0)])}`,
            ...places.map((k) => `${mid(k).toFixed(1)},${y0(a[slotAt(l, k)]).toFixed(1)}`),
            `${x(l.len)},${y0(a[slotAt(l, l.len - 1)])}`,
        ];
        el(s, 'polygon', { points: [...edge(t.uHi), ...edge(t.uLo).reverse()].join(' '), fill: C.band });
        if (cold) freezing(s, L, w - R, y0(32));
        const color = (v: number) => (v > 0 ? C.warm : v < 0 ? C.cool : C.calm);
        const bw = Math.max(1.4, Math.min(18, step - (step > 8 ? 4 : 0.9)));
        if (weekly) {
            for (let k = 0; k < l.len; k += 7) {
                const week = mine.filter((d) => d.k >= k && d.k < k + 7);
                if (!week.length) continue;
                const [a, b] = [mean(week.map((d) => t.hi[d.i])), mean(week.map((d) => t.lo[d.i]))];
                const mostly = (v: number) => week.filter((d) => t.state[d.i] === v).length * 2 > week.length;
                const fill = color(mostly(1) ? 1 : mostly(-1) ? -1 : 0);
                el(s, 'rect', {
                    x: x(k) + 0.8,
                    width: step * Math.min(7, l.len - k) - 1.6,
                    y: y0(a),
                    height: Math.max(2, y0(b) - y0(a)),
                    rx: 2,
                    fill,
                });
            }
        } else {
            for (const d of mine) {
                const cx = mid(d.k);
                const [a, b] = [y0(t.hi[d.i]), y0(t.lo[d.i])];
                el(s, 'rect', { x: cx - bw / 2, width: bw, y: a, height: Math.max(2, b - a), rx: Math.min(4, bw / 2), fill: color(t.state[d.i]) });
                if (step <= 26) continue;
                el(s, 'text', { x: cx, y: a - 6, 'text-anchor': 'middle', class: 'strong halo' }, Math.round(t.hi[d.i]));
                el(s, 'text', { x: cx, y: b + 15, 'text-anchor': 'middle', class: 'halo' }, Math.round(t.lo[d.i]));
            }
        }
        if (step <= 26 && mine.length) {
            const hot = mine.reduce((a, d) => (t.hi[d.i] > t.hi[a.i] ? d : a));
            const low = mine.reduce((a, d) => (t.lo[d.i] < t.lo[a.i] ? d : a));
            const say = (d: { k: number; i: number }, a: number[], dy: number) => {
                const cx = mid(d.k);
                const day = t.days[d.i];
                if (weekly) el(s, 'circle', { cx, cy: y0(a[d.i]), r: 4, fill: C.ink, stroke: C.card, 'stroke-width': 2 });
                const anchor = cx < L + 45 ? 'start' : cx > w - R - 45 ? 'end' : 'middle';
                el(s, 'text', { x: cx, y: y0(a[d.i]) + dy, 'text-anchor': anchor, class: 'strong halo' }, `${deg(a[d.i])}, ${M[day.m]} ${day.d}`);
            };
            say(hot, t.hi, -7);
            say(low, t.lo, 16);
        }
        if (cold) el(s, 'text', { x: w - R - 4, y: y0(32) - 6, 'text-anchor': 'end', class: 'halo' }, 'Freezing, 32°');
    } else {
        if (cold) freezing(s, L, w - R, y0(32));
        const under = el(s, 'g');
        const layer = el(s, 'g');
        el(lots ? s : under, 'path', {
            d: path(places.map((k) => usual[slotAt(l, k)])),
            fill: 'none',
            stroke: lots ? C.ink : C.calm,
            'stroke-width': 2,
            'stroke-dasharray': '2 5',
            'stroke-linecap': 'round',
        });
        const ends: Array<{ y: number; k: number; at: number; to: number }> = [];
        for (const y of l.years) {
            const raw = places.map((k) => {
                const i = dayAt(t, l, y, k);
                return i < 0 ? null : side[i];
            });
            const v = raw.map((q, k) => {
                if (q === null || !smoothed) return q;
                return mean(raw.slice(Math.max(0, k - 3), k + 4).filter((z): z is number => z !== null));
            });
            // A leap day the year does not have is not a gap.
            const feb = places.find((k) => slotAt(l, k) === 59) ?? 0;
            const [before, after] = [v[feb - 1] ?? null, v[feb + 1] ?? null];
            if (feb > 0 && v[feb] === null && before !== null && after !== null) v[feb] = (before + after) / 2;
            const color = lots ? shade(t, y) : INK[l.inks[y]];
            const g = el(layer, 'g');
            const round = { fill: 'none', 'stroke-linejoin': 'round', 'stroke-linecap': 'round', d: path(v) };
            const halo = el(g, 'path', { ...round, stroke: C.card, 'stroke-width': lots ? 6 : 5 });
            const line = el(g, 'path', { ...round, stroke: color, 'stroke-width': 2.2 });
            lines[y] = { g, halo, line, v };
            const k = v.reduce<number>((a, q, n) => (q === null ? a : n), -1);
            if (k >= 0) ends.push({ y, k, at: y0(v[k] as number), to: y0(v[k] as number) + 4 });
        }
        // Each line carries its year at its end. Labels that would touch are spread around their own middle, inside the chart.
        ends.sort((a, b) => a.at - b.at);
        const gap = lots ? 13 : 15;
        const groups: (typeof ends)[] = [];
        for (const e of ends) {
            const g = groups.find((q) => Math.abs(q[0].k - e.k) * step < 60);
            if (g) g.push(e);
            else groups.push([e]);
        }
        for (const g of groups) {
            const pools: Array<{ v: number; n: number }> = [];
            g.forEach((e, n) => {
                pools.push({ v: e.to - n * gap, n: 1 });
                while (pools.length > 1 && pools[pools.length - 2].v > pools[pools.length - 1].v) {
                    const b = pools.pop() as { v: number; n: number };
                    const a = pools.pop() as { v: number; n: number };
                    pools.push({ v: (a.v * a.n + b.v * b.n) / (a.n + b.n), n: a.n + b.n });
                }
            });
            const at = pools.flatMap((p) => Array<number>(p.n).fill(p.v));
            const lx = mid(Math.max(...g.map((e) => e.k))) + 9;
            g.forEach((e, n) => {
                const to = Math.max(top + 4 + n * gap, Math.min(h - bottom + 4 - (g.length - 1 - n) * gap, at[n] + n * gap));
                const fill = lots ? shade(t, e.y) : INK[l.inks[e.y]];
                lines[e.y].dot = el(s, 'circle', { cx: mid(e.k), cy: e.at, r: 4, fill, stroke: C.card, 'stroke-width': 2 });
                lines[e.y].label = el(s, 'text', { x: lx, y: to, class: 'strong halo' }, yearShort(l, e.y, wide));
            });
        }
    }

    let marked: number | null = null;
    const mark = (y: number) => {
        if (!lots || y === marked || !lines[y]) return;
        marked = y;
        for (const q of l.years) {
            const o = lines[q];
            const on = q === y;
            const c = on ? PICKED : shade(t, q);
            o.line.setAttribute('stroke', c);
            o.line.setAttribute('stroke-width', String(on ? (wide ? 3 : 2.4) : wide ? 1.5 : 1));
            o.halo.setAttribute('visibility', on ? 'visible' : 'hidden');
            o.dot?.setAttribute('fill', c);
            o.dot?.setAttribute('r', on ? '4.5' : '3.5');
            o.label?.setAttribute('class', on ? 'strong halo' : 'halo');
        }
        lines[y].g.parentNode?.append(lines[y].g);
    };
    mark(l.focus);

    // Pointing, and the arrow keys.
    const hair = el(s, 'line', { y1: top, y2: h - bottom, stroke: C.ink, 'stroke-width': 1, visibility: 'hidden' });
    const any = (k: number) => l.years.some((y) => dayAt(t, l, y, k) >= 0);
    let cursor = -1;
    const show = (k: number, at?: At, py?: number) => {
        cursor = k;
        hair.setAttribute('visibility', k < 0 ? 'hidden' : 'visible');
        if (k < 0) {
            hideTip();
            onMark(null, false);
            return;
        }
        hair.setAttribute('x1', String(mid(k)));
        hair.setAttribute('x2', String(mid(k)));
        const where = at ?? onScreen(s, mid(k));
        const date = (y: number) => t.days[dayAt(t, l, y, k)];
        if (!many) return showTip(where, longDate(date(l.years[0])), dayLines(t, date(l.years[0])));
        const here = l.years.filter((y) => dayAt(t, l, y, k) >= 0);
        const title = `${MONTHS[date(here[0]).m]} ${date(here[0]).d}`;
        const slot = slotAt(l, k);
        if (!lots) {
            const rows = l.years.map(
                (y) => `${yearName(l, y)}: ${here.includes(y) ? `${deg(t.hi[date(y).i])} and ${deg(t.lo[date(y).i])}` : 'no reading'}`,
            );
            return showTip(where, title, [...rows, `Usual: ${deg(t.uHi[slot])} and ${deg(t.uLo[slot])}`]);
        }
        const height = (y: number) => y0(lines[y].v[k] as number);
        if (py !== undefined) {
            const y = here.reduce((a, b) => (Math.abs(height(b) - py) < Math.abs(height(a) - py) ? b : a));
            mark(y);
            onMark(y, false);
        }
        const first = here.filter((y) => y === marked);
        const rest = here.filter((y) => y !== marked).sort((a, b) => side[date(b).i] - side[date(a).i]);
        showTip(where, `${title}, ${l.side === 'hi' ? 'highs' : 'lows'}`, [
            ...[...first, ...rest].map((y) => `${yearName(l, y)}: ${deg(side[date(y).i])}`),
            `Usual: ${deg(usual[slot])}`,
        ]);
    };
    track(s, (p) => {
        const k = p ? Math.floor((p.x - L) / step) : -1;
        if (p && k >= 0 && k < l.len && any(k)) show(k, p.at, p.y);
        else show(-1);
    });
    s.addEventListener('click', () => {
        if (lots && marked !== null) onMark(marked, true);
    });
    onKeys(
        host,
        (key) => {
            const go = KEYS[key];
            if (!go) return false;
            let k = Math.max(0, Math.min(l.len - 1, (cursor < 0 ? (go > 0 ? -1 : l.len) : cursor) + go));
            while (k > 0 && k < l.len - 1 && !any(k)) k += Math.sign(go);
            if (any(k)) show(k);
            return true;
        },
        () => show(-1),
    );
    return { weekly, smoothed, cold, mark };
}

// ---- the whole year ------------------------------------------------------------------------------------------------------------------------------
export function facts(t: Town): Array<{ value: string; unit: string; label: string; by: number[]; color: string }> {
    const warmer = [80, 90].map((v) => ({ v, c: perYear(t, (i) => t.hi[i] >= v) }));
    const heat = [{ v: 100, c: t.hot }, warmer[1], warmer[0]].find((h) => h.c.year >= 5) ?? warmer[1];
    const days = (c: PerYear, plain: string, one: string, color: string, unit = 'day') => {
        const n = Math.round(c.year);
        return { value: String(n), unit: n === 1 ? unit : `${unit}s`, label: `${n === 1 ? one : plain}${peak(c.by)}`, by: c.by, color };
    };
    return [
        days(heat.c, `reach ${heat.v}° or hotter`, `reaches ${heat.v}° or hotter`, C.warm),
        days(t.cold, 'fall to freezing', 'falls to freezing', C.cool, 'night'),
        {
            value: t.wet.year.toFixed(0),
            unit: 'inches',
            label: `of rain${t.cold.year > 40 ? ' and melted snow' : ''}${peak(t.wet.by)}`,
            by: t.wet.by,
            color: C.cool,
        },
        days(t.gusty, 'have gusts of 40 mph or more', 'has gusts of 40 mph or more', C.wind[1]),
        ...(t.clear.year ? [days(t.clear, 'are clear or mostly clear', 'is clear or mostly clear', C.gold)] : []),
    ];
}
export function drawSpark(host: HTMLElement, by: number[], color: string) {
    const s = el(host, 'svg', { viewBox: '0 0 156 34', width: 156, height: 34, 'aria-hidden': 'true' });
    host.replaceChildren(s);
    const top = Math.max(...by, 0.001);
    by.forEach((b, m) => {
        const h = Math.max(1, (b / top) * 30);
        el(s, 'path', { d: cap(m * 13, 32 - h, 10, h, 2), fill: b > 0 ? color : C.grid });
    });
}

// ---- the months ------------------------------------------------------------------------------------------------------------------------------------
export const kindsByMonth = (t: Town) => KINDS.map((k) => perYear(t, (i) => k.test(t.hi[i])));
export function drawMonths(host: HTMLElement, t: Town, kind: number | null) {
    const by = kindsByMonth(t);
    const wide = wideText();
    const { s, w, h } = svgIn(host, 368, 'Days of each kind in each month');
    const [L, top, base] = [wide ? 118 : 62, 14, 268];
    const bw = (w - L) / 12;
    const cw = Math.min(56, bw - 8);
    const y = (v: number) => base - (v / 31) * (base - top);
    gridLines(s, L, w, y, [0, 10, 20, 30], (v) => (v === 30 ? '30 days' : v));
    (wide ? ['Usual high', 'Usual low', 'Freezing nights'] : ['High', 'Low', 'Freezing']).forEach((l, k) => {
        el(s, 'line', { x1: 0, x2: w, y1: base + 29 + k * 25, y2: base + 29 + k * 25, stroke: C.grid });
        el(s, 'text', { x: 0, y: base + 45 + k * 25 }, l);
    });
    MONTHS.forEach((name, m) => {
        const cx = L + bw * (m + 0.5);
        const parts = KINDS.map((k, n) => ({ ...k, v: by[n].by[m], fill: k.color })).filter((p) => p.v >= 0.05);
        if (kind === null) stack(s, cx, cw, y, parts);
        else {
            const v = by[kind].by[m];
            if (v >= 0.05) stack(s, cx, cw, y, [{ v, fill: KINDS[kind].color }]);
            el(s, 'text', { x: cx, y: y(v) - 6, 'text-anchor': 'middle', class: 'strong' }, v > 0 && v < 0.5 ? '<1' : Math.round(v));
        }
        const days = t.days.filter((d) => d.m === m && d.y < t.lastYear);
        const middle = (a: number[]) => deg(quantile(days.map((d) => a[d.i]).filter(known), 0.5));
        const cold = t.cold.by[m];
        const row: Array<[string | number, boolean]> = [
            [wide ? M[m] : M[m][0], true],
            [middle(t.hi), true],
            [middle(t.lo), false],
            [cold < 0.05 ? '–' : cold < 1 ? '<1' : Math.round(cold), false],
        ];
        row.forEach(([v, strong], k) => el(s, 'text', { x: cx, y: base + 20 + k * 25, 'text-anchor': 'middle', class: strong ? 'strong' : '' }, v));
        hit(s, { x: L + bw * m, y: top, width: bw, height: h - top }, name, [
            `Usually ${middle(t.hi)} and ${middle(t.lo)}`,
            ...[...parts].reverse().map((p) => `${p.name}: ${p.v < 1 ? 'under 1 day' : plural(Math.round(p.v), 'day', 'days')}`),
            cold >= 0.05 ? `Freezing nights: ${cold < 1 ? 'under 1' : Math.round(cold)}` : '',
        ]);
    });
}

// ---- rain ---------------------------------------------------------------------------------------------------------------------------------------------
export interface Season {
    y: number;
    days: Day[];
    /** Inches since October 1, by day. */
    at: number[];
    total: number;
}
export const rainSeasons = (t: Town): Season[] =>
    t.seasons.map((y) => {
        const days = seasonDays(t, y);
        let a = 0;
        const at = days.map((d) => (a += t.rain[d.i] || 0));
        return { y, days, at, total: a };
    });

export function drawRain(host: HTMLElement, t: Town, seasons: Season[], chosen: number) {
    const me = seasons.find((l) => l.y === chosen) ?? seasons[seasons.length - 1];
    const wettest = seasons.reduce((a, l) => (l.total > a.total ? l : a));
    // A season that is not over is not the driest.
    const over = seasons.filter((l) => l.days.length > 360);
    const driest = (over.length ? over : seasons).reduce((a, l) => (l.total < a.total ? l : a));
    const wide = wideText();
    const { s, w, h } = svgIn(host, 380);
    const [L, R, top, base, pt, pb] = [34, wide ? 92 : 14, 12, 270, 300, 352];
    const max = wettest.total * 1.05 || 1;
    const x = (d: number) => L + (d / 366) * (w - L - R);
    const y = (v: number) => base - (v / max) * (base - top);
    gridLines(s, L, w - R, y, steps(0, max, max > 25 ? 10 : max > 12 ? 5 : 2), (v) => v);
    const path = (l: Season) => l.at.map((v, i) => `${i ? 'L' : 'M'}${x(fromOct(l.days[i].slot)).toFixed(1)},${y(v).toFixed(1)}`).join('');
    seasons
        .filter((l) => l !== me)
        .forEach((l) => el(s, 'path', { d: path(l), fill: 'none', stroke: '#CDC2AE', 'stroke-width': 1.5, 'stroke-linejoin': 'round' }));
    el(s, 'path', { d: path(me), fill: 'none', stroke: C.cool, 'stroke-width': 2.5, 'stroke-linejoin': 'round' });
    if (wide) {
        const used: Season[] = [];
        for (const l of [me, wettest, driest]) {
            if (used.some((u) => u === l || Math.abs(y(u.total) - y(l.total)) < 30)) continue;
            used.push(l);
            el(s, 'text', { x: w - R + 8, y: y(l.total) + 1, class: 'strong' }, `${l.total.toFixed(1)} in`);
            el(s, 'text', { x: w - R + 8, y: y(l.total) + 15 }, l === me ? seasonShort(l.y) : l === wettest ? 'Wettest' : 'Driest');
        }
    }
    // The storms of the chosen season, day by day, on the same dates.
    const most = Math.max(1, ...t.rain.filter(known));
    el(s, 'text', { x: L, y: pt - 6 }, 'Rain on each day');
    el(s, 'line', { x1: L, x2: w - R, y1: pb, y2: pb, stroke: C.grid });
    for (const d of me.days) {
        const v = t.rain[d.i];
        if (!(v >= 0.01)) continue;
        const height = Math.max(1.5, (v / most) * (pb - pt));
        el(s, 'rect', { x: x(fromOct(d.slot)), y: pb - height, width: Math.max(2, x(1) - x(0) - 0.4), height, rx: 1, fill: C.cool });
    }
    for (let k = 0; k < 12; k++) {
        const m = (k + 9) % 12;
        el(s, 'text', { x: x(fromOct(MSTART[m])) + 2, y: h - 8 }, wide ? M[m] : M[m][0]);
    }
    const hair = el(s, 'line', { y1: top, y2: pb, stroke: C.ink, visibility: 'hidden' });
    const dot = el(s, 'circle', { r: 5, fill: C.cool, stroke: C.card, 'stroke-width': 2, visibility: 'hidden' });
    let cursor = -1;
    const show = (i: number, at?: At) => {
        cursor = i;
        [hair, dot].forEach((e) => e.setAttribute('visibility', i < 0 ? 'hidden' : 'visible'));
        if (i < 0) return hideTip();
        const d = me.days[i];
        const cx = x(fromOct(d.slot));
        hair.setAttribute('x1', String(cx));
        hair.setAttribute('x2', String(cx));
        dot.setAttribute('cx', String(cx));
        dot.setAttribute('cy', String(y(me.at[i])));
        const middle = quantile(
            seasons.filter((l) => l.at.length > i).map((l) => l.at[i]),
            0.5,
        );
        showTip(at ?? onScreen(s, cx), longDate(d), [
            `${me.at[i].toFixed(1)} in so far`,
            `Middle season by this date: ${middle.toFixed(1)} in`,
            t.rain[d.i] >= 0.01 ? `Rain that day: ${inches(t.rain[d.i])} in` : 'Dry that day',
        ]);
    };
    track(s, (p) => {
        const n = p ? Math.round(((p.x - L) / (w - L - R)) * 366) : -1;
        let i = -1;
        if (n >= 0 && n <= 366) me.days.forEach((d, k) => (i = fromOct(d.slot) <= n ? k : i));
        show(i, p?.at);
    });
    onKeys(
        host,
        (key) => {
            const go = KEYS[key];
            if (!go) return false;
            show(cursor < 0 ? me.days.length - 1 : Math.max(0, Math.min(me.days.length - 1, cursor + go)));
            return true;
        },
        () => show(-1),
    );
}

/** One dot for the total of each month in each complete year. */
export function drawDots(host: HTMLElement, t: Town) {
    const { s, w } = svgIn(host, 412, 'The rain of each month in each year');
    const totals = MONTHS.map((_, m) =>
        t.full.map((yr) => ({ yr, m, v: sum(t.days.filter((d) => d.y === yr && d.m === m).map((d) => t.rain[d.i] || 0)) })),
    );
    const most = Math.max(1, ...totals.flat().map((c) => c.v));
    const max = most > 8 ? Math.ceil(most / 2) * 2 : Math.ceil(most);
    const [L, base] = [26, 384];
    const bw = (w - L) / 12;
    const y = (v: number) => base - (v / max) * (base - 16);
    gridLines(s, L, w, y, steps(0, max, max > 8 ? 2 : 1), (v) => v);
    const dots = totals.flatMap((c, m) => {
        const cx = L + bw * (m + 0.5);
        const row = c.map((p) => ({ ...p, x: cx, y: y(p.v), e: el(s, 'circle', { cx, cy: y(p.v), r: 4.5, fill: C.cool, 'fill-opacity': 0.45 }) }));
        const q = y(
            quantile(
                c.map((p) => p.v),
                0.5,
            ),
        );
        el(s, 'line', { x1: cx - bw * 0.36, x2: cx + bw * 0.36, y1: q, y2: q, stroke: C.ink, 'stroke-width': 2.5, 'stroke-linecap': 'round' });
        el(s, 'text', { x: cx, y: 404, 'text-anchor': 'middle' }, bw > 30 ? M[m] : M[m][0]);
        return row;
    });
    const big = dots.reduce((a, c) => (c.v > a.v ? c : a));
    const left = big.m > 8;
    el(
        s,
        'text',
        { x: big.x + (left ? -9 : 9), y: big.y + 4, 'text-anchor': left ? 'end' : 'start', class: 'strong halo' },
        `${M[big.m]} ${big.yr}: ${big.v.toFixed(1)} in`,
    );
    track(s, (p) => {
        const on = p && dots.reduce((a, c) => (Math.hypot(c.x - p.x, c.y - p.y) < Math.hypot(a.x - p.x, a.y - p.y) ? c : a));
        dots.forEach((d) => d.e.setAttribute('fill-opacity', d === on ? '1' : '0.45'));
        if (!p || !on) return;
        const same = totals[on.m].map((c) => c.v);
        showTip(p.at, `${MONTHS[on.m]} ${on.yr}`, [
            `${inches(on.v)} inches`,
            `Middle ${MONTHS[on.m]}: ${inches(quantile(same, 0.5))} in`,
            `Driest ${inches(Math.min(...same))}, wettest ${inches(Math.max(...same))}`,
        ]);
    });
}

// ---- wind -----------------------------------------------------------------------------------------------------------------------------------------------
export const COMPASS = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
export const COMPASS_WORDS = [
    'north',
    'north-northeast',
    'northeast',
    'east-northeast',
    'east',
    'east-southeast',
    'southeast',
    'south-southeast',
    'south',
    'south-southwest',
    'southwest',
    'west-southwest',
    'west',
    'west-northwest',
    'northwest',
    'north-northwest',
];
export const GUSTS = [
    { name: '30 to 39 mph', test: (v: number) => v >= 30 && v < 40 },
    { name: '40 to 49 mph', test: (v: number) => v >= 40 && v < 50 },
    { name: '50 mph or more', test: (v: number) => v >= 50 },
];
/** For each month, the side the wind comes from most, and its share of days (that point of the compass and the two beside it). */
export function windFrom(t: Town): Array<{ k: number; share: number } | null> {
    return M.map((_, m) => {
        const c = Array<number>(16).fill(0);
        for (const d of t.days) if (d.m === m && d.y < t.lastYear && known(t.dir[d.i])) c[Math.round(t.dir[d.i] / 22.5) % 16]++;
        const all = sum(c);
        if (!all) return null;
        const share = c.map((v, k) => (c[(k + 15) % 16] + v + c[(k + 1) % 16]) / all);
        const k = share.indexOf(Math.max(...share));
        return { k, share: share[k] };
    });
}
export const gustsByMonth = (t: Town) => GUSTS.map((g) => perYear(t, (i) => g.test(t.gust[i])));

export function drawWind(host: HTMLElement, t: Town) {
    const by = gustsByMonth(t);
    const from = windFrom(t);
    const wide = wideText();
    const { s, w, h } = svgIn(host, 338, 'Days with strong gusts in each month, and the side the wind comes from');
    const [L, top, base] = [62, 18, 232];
    const max = Math.max(10, Math.ceil(Math.max(...M.map((_, m) => sum(by.map((b) => b.by[m])))) / 5) * 5);
    const y = (v: number) => base - (v / max) * (base - top);
    const bw = (w - L) / 12;
    const cw = Math.min(56, bw - 8);
    gridLines(s, L, w, y, steps(0, max, 5), (v) => (v === max ? `${v} days` : v));
    if (wide) el(s, 'text', { x: 0, y: base + 56 }, 'From');
    MONTHS.forEach((name, m) => {
        const cx = L + bw * (m + 0.5);
        const all = stack(
            s,
            cx,
            cw,
            y,
            by.map((b, n) => ({ v: b.by[m], fill: C.wind[n] })).filter((p) => p.v > 0.04),
        );
        el(s, 'text', { x: cx, y: base + 20, 'text-anchor': 'middle', class: 'strong' }, wide ? M[m] : M[m][0]);
        const side = from[m];
        if (side) {
            const g = el(s, 'g', { transform: `translate(${cx} ${base + 52}) rotate(${side.k * 22.5 + 180})` });
            el(g, 'path', { d: 'M0,-15L7,-3H2.2V14H-2.2V-3H-7Z', fill: side.share >= 0.5 ? C.ink : C.calm });
            if (wide || m % 2 === 0) el(s, 'text', { x: cx, y: base + 88, 'text-anchor': 'middle' }, COMPASS[side.k]);
        }
        hit(s, { x: L + bw * m, y: top, width: bw, height: h - top }, name, [
            `${all < 1 ? 'Under 1 day' : plural(Math.round(all), 'day', 'days')} with gusts of 30 mph or more`,
            ...GUSTS.map((g, n) => `${g.name}: ${by[n].by[m].toFixed(1)} days`).reverse(),
            side ? `Wind mostly from around the ${COMPASS_WORDS[side.k]}, on ${Math.round(side.share * 100)}% of days` : '',
        ]);
    });
}

// ---- sun --------------------------------------------------------------------------------------------------------------------------------------------------
/** Hours of full-strength sun a day in each month (1 kWh a square meter is one), or null where there are no values. */
export function sunHours(t: Town): number[] | null {
    const by = M.map((_, m) => t.days.filter((d) => d.m === m && d.y < t.lastYear && known(t.solar[d.i])).map((d) => t.solar[d.i] / 3.6));
    return by.every((a) => a.length) ? by.map(mean) : null;
}
export function drawSun(host: HTMLElement, hours: number[]) {
    const { s, w } = svgIn(host, 280, 'Hours of full-strength sun a day in each month');
    const [L, base] = [26, 250];
    const max = Math.ceil(Math.max(...hours));
    const y = (v: number) => base - (v / max) * (base - 24);
    const bw = (w - L) / 12;
    const cw = Math.min(40, bw - 6);
    gridLines(s, L, w, y, steps(0, max, 2), (v) => v);
    hours.forEach((v, m) => {
        const cx = L + bw * (m + 0.5);
        el(s, 'path', { d: cap(cx - cw / 2, y(v), cw, base - y(v), 4), fill: C.gold });
        if (bw > 24) el(s, 'text', { x: cx, y: y(v) - 6, 'text-anchor': 'middle', class: 'strong' }, v.toFixed(1));
        el(s, 'text', { x: cx, y: 270, 'text-anchor': 'middle' }, bw > 30 ? M[m] : M[m][0]);
        hit(s, { x: L + bw * m, y: 0, width: bw, height: 280 }, MONTHS[m], [
            `${v.toFixed(1)} sun hours a day`,
            'A 1 kW panel lying flat would make up to this many kWh a day, before losses.',
        ]);
    });
}

// ---- snow -------------------------------------------------------------------------------------------------------------------------------------------------
/** Days with an inch or more on the ground in each winter. */
export const snowDays = (t: Town) => t.seasons.map((y) => ({ y, days: seasonDays(t, y).filter((d) => t.snow[d.i] >= 1).length }));
export function drawSnow(host: HTMLElement, t: Town) {
    const winters = snowDays(t);
    const { s, w } = svgIn(host, 26 + winters.length * 30, 'Snow on the ground on each day of each winter');
    const L = 74;
    const length = 212; // October to April
    const cw = (w - L - 60) / length;
    [9, 10, 11, 0, 1, 2, 3].forEach((m) => el(s, 'text', { x: L + fromOct(MSTART[m]) * cw, y: 14 }, M[m]));
    winters.forEach((winter, k) => {
        const top = 24 + k * 30;
        el(s, 'text', { x: 0, y: top + 17 }, seasonShort(winter.y));
        el(s, 'rect', { x: L, y: top, width: length * cw, height: 25, fill: C.ground });
        for (const d of seasonDays(t, winter.y)) {
            const o = fromOct(d.slot);
            const v = t.snow[d.i];
            if (o >= length || !(v >= 1)) continue;
            const fill = mix('#A9CBE8', '#0E3E6E', Math.sqrt(Math.min(1, v / 24)));
            const r = el(s, 'rect', { x: L + o * cw, y: top, width: cw * (d.slot === 58 && d.y % 4 ? 2 : 1) + 0.4, height: 25, fill });
            r.addEventListener('pointermove', (e) => showTip({ x: e.clientX, y: e.clientY }, longDate(d), [`${v.toFixed(0)} in on the ground`]));
            r.addEventListener('pointerleave', hideTip);
        }
        el(s, 'text', { x: L + length * cw + 8, y: top + 17, class: 'strong' }, plural(winter.days, 'day', 'days'));
    });
}

// ---- every day -------------------------------------------------------------------------------------------------------------------------------------------
export interface EveryKind {
    label: string;
    say: string;
    ramp: string[];
    ends: (t: Town) => [string, string];
    has: (t: Town, i: number) => boolean;
    color: (t: Town, i: number) => string;
}
export const EVERY: Record<'off' | 'hi' | 'lo' | 'rain' | 'gust', EveryKind> = {
    off: {
        label: 'Warm or cool for the date',
        say: 'Rust is warmer than usual for the date and blue is cooler. Long runs of one color are heat waves, cold spells and mild winters.',
        ramp: ['#1F5A94', C.ground, '#A8431F'],
        ends: () => ['18° cooler', '18° warmer'],
        has: (t, i) => known(t.off[i]),
        color: (t, i) => mix(C.ground, t.off[i] > 0 ? '#A8431F' : '#1F5A94', Math.pow(Math.min(1, Math.abs(t.off[i]) / 18), 0.8)),
    },
    hi: {
        label: 'Highs',
        say: 'Darker is hotter. Compare how long the dark stretch lasts from one summer to the next.',
        ramp: ['#FBF1E6', '#D9794D', '#8A2F10'],
        ends: (t) => [deg(t.min), deg(t.max)],
        has: (t, i) => known(t.hi[i]),
        color: (t, i) => mix('#FBF1E6', '#8A2F10', Math.pow((t.hi[i] - t.min) / (t.max - t.min), 1.7)),
    },
    lo: {
        label: 'Lows',
        say: 'Darker is colder. The dark stretch is the season to protect pipes and plants.',
        ramp: ['#143F6B', '#7FA6C8', '#EEF4F8'],
        ends: (t) => [deg(t.min), '70° and up'],
        has: (t, i) => known(t.lo[i]),
        color: (t, i) => mix('#143F6B', '#EEF4F8', Math.pow(Math.max(0, (t.lo[i] - t.min) / (70 - t.min)), 0.8)),
    },
    rain: {
        label: 'Rain',
        say: 'Each mark is a wet day. Darker is more rain, and the blank stretches are dry.',
        ramp: ['#A9CBE8', '#5B8DBE', '#0E3E6E'],
        ends: () => ['A trace', '1.5 in or more'],
        has: (t, i) => known(t.rain[i]),
        color: (t, i) => (t.rain[i] < 0.01 ? C.ground : mix('#A9CBE8', '#0E3E6E', Math.sqrt(Math.min(1, t.rain[i] / 1.5)))),
    },
    gust: {
        label: 'Wind',
        say: 'Each mark is a day with a gust of 25 mph or more. Darker is stronger.',
        ramp: ['#BFE0DB', '#3E9A8F', '#073F39'],
        ends: () => ['25 mph', '60 mph or more'],
        has: (t, i) => known(t.gust[i]),
        color: (t, i) => (t.gust[i] < 25 ? C.ground : mix('#BFE0DB', '#073F39', Math.min(1, (t.gust[i] - 25) / 35))),
    },
};

/** One row for each year and one cell for each day. A click, or a second tap, opens the day's month. */
export function drawEvery(host: HTMLElement, t: Town, kind: EveryKind, open: (y: number, m: number) => void) {
    const wide = wideText();
    const w = Math.max(260, host.clientWidth);
    const [L, row, gap, top] = [42, wide ? 26 : 22, 4, 22];
    const h = top + t.years.length * (row + gap);
    const dpr = Math.min(3, window.devicePixelRatio || 1);
    const c = document.createElement('canvas');
    c.width = w * dpr;
    c.height = h * dpr;
    c.style.height = `${h}px`;
    host.replaceChildren(c);
    const g = c.getContext('2d');
    if (!g) return;
    const cw = (w - L) / 366;
    const place = (d: Day) => ({ x: L + d.slot * cw, y: top + (d.y - t.firstYear) * (row + gap) });
    const paint = (at: number) => {
        g.setTransform(dpr, 0, 0, dpr, 0, 0);
        g.clearRect(0, 0, w, h);
        g.font = "500 12px 'Inter', sans-serif";
        g.fillStyle = C.soft;
        M.forEach((name, m) => g.fillText(wide ? name : name[0], L + MSTART[m] * cw + 1, 13));
        t.years.forEach((y, k) => g.fillText(String(y), 0, top + k * (row + gap) + row / 2 + 4));
        for (const d of t.days) {
            if (!kind.has(t, d.i)) continue;
            g.fillStyle = kind.color(t, d.i);
            const p = place(d);
            g.fillRect(p.x, p.y, cw * (d.slot === 58 && d.y % 4 ? 2 : 1) + 0.35, row);
        }
        if (at < 0) return;
        const p = place(t.days[at]);
        g.strokeStyle = C.ink;
        g.lineWidth = 2;
        g.strokeRect(p.x - 2, p.y - 2, cw + 4, row + 4);
    };
    paint(-1);
    let cursor = -1;
    let tapped = -2; // the day under the finger before this tap; -2 for a mouse
    const show = (i: number, at?: At) => {
        cursor = i;
        paint(i);
        if (i < 0) return hideTip();
        const p = place(t.days[i]);
        const r = c.getBoundingClientRect();
        showTip(at ?? { x: r.left + p.x, y: r.top + p.y }, longDate(t.days[i]), dayLines(t, t.days[i]));
    };
    const over = (e: PointerEvent) => {
        const r = c.getBoundingClientRect();
        const slot = Math.floor((e.clientX - r.left - L) / cw);
        const y = t.years[Math.floor((e.clientY - r.top - top) / (row + gap))];
        const i = slot >= 0 && slot < 366 && y !== undefined ? indexOf(t, y, slot) : -1;
        show(i >= 0 && known(t.off[i]) ? i : -1, { x: e.clientX, y: e.clientY });
    };
    const month = () => {
        const d = t.days[cursor];
        if (d) open(d.y, d.m);
    };
    c.onpointerdown = (e) => {
        tapped = e.pointerType === 'touch' ? cursor : -2;
        over(e);
    };
    c.onpointermove = over;
    c.onpointerleave = (e) => {
        if (e.pointerType !== 'touch') show(-1);
    };
    c.onclick = () => {
        if (cursor >= 0 && (tapped === -2 || tapped === cursor)) month();
    };
    onKeys(
        host,
        (key) => {
            if (key === 'Enter') {
                month();
                return cursor >= 0;
            }
            const go = ({ ArrowRight: 1, ArrowLeft: -1, ArrowDown: 365, ArrowUp: -365 } as Record<string, number>)[key];
            if (!go) return false;
            show(cursor < 0 ? t.days.length - 1 : Math.max(0, Math.min(t.days.length - 1, cursor + go)));
            return true;
        },
        () => show(-1),
    );
}
