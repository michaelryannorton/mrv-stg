/**
 * The drawings on Garden & Grow. The page has one date: a chart that shows it returns a function that moves it, so that dragging
 * does not draw the chart again. The figures come from ./model.ts and the sentences from ./words.ts.
 */
import { M, MLEN, monthOf, MONTHS, MSTART } from '../town/days';
import { C, cap, el, gridLines, mix, steps, svgIn, wideText } from '../town/svg';
import { ahead, coldFor, CROPS, FRUITS, soaking, sowingRuns, type Cold, type Garden, type GroundMarks, type Sowing, type Water } from './model';
import { between, coldWords, percent, rowWords, soakDays, whole } from './words';

export const INK = {
    grow: '#5F8A55',
    frost: '#4F86BE',
    hard: '#173E73',
    best: '#4B7A42',
    fair: '#B7CFA6',
    cold: '#CFDEEC',
    hot: '#F3D3C2',
    rain: '#7FA9D2',
    winter: '#2F6296',
};
export type Mark = (date: number) => void;
export interface Dated {
    mark: Mark;
    /** Where the year begins and ends across the drawing, for a drag. */
    from: number;
    to: number;
}

const months = (s: SVGElement, x: (d: number) => number, y: number) =>
    M.forEach((m, i) => el(s, 'text', { x: x(MSTART[i] + MLEN[i] / 2), y, 'text-anchor': 'middle' }, wideText() ? m : m[0]));

/** The line that stands at the date. */
function dateLine(s: SVGElement, x: (d: number) => number, top: number, foot: number): Mark {
    const line = el(s, 'line', { y1: top, y2: foot, stroke: C.ink, 'stroke-width': 2.2 });
    const knob = el(s, 'circle', { cy: top, r: 5, fill: C.ink });

    return (d) => {
        const at = x(d + 0.5);
        line.setAttribute('x1', String(at));
        line.setAttribute('x2', String(at));
        knob.setAttribute('cx', String(at));
    };
}

// ---- the date bar -----------------------------------------------------------------------------------------------------------------------
/** The year in one band: the bluer, the more years had frost risk still ahead in spring, or already begun in fall. */
export function drawBar(host: HTMLElement, g: Garden): Dated {
    const { s, w } = svgIn(host, 34);
    const x = (d: number) => (d / 366) * w;
    const fill = el(el(s, 'defs'), 'linearGradient', { id: 'garden-cold' });
    for (let d = 0; d <= 366; d += 3)
        el(fill, 'stop', { offset: d / 366, 'stop-color': mix('#EDE8D6', INK.frost, ahead(g, Math.min(365, d)) / g.years.length) });
    el(s, 'rect', { x: 0, y: 5, width: w, height: 24, rx: 7, fill: 'url(#garden-cold)' });
    M.forEach((m, i) => {
        if (i) el(s, 'line', { x1: x(MSTART[i]), x2: x(MSTART[i]), y1: 5, y2: 29, stroke: C.card });
        el(s, 'text', { x: x(MSTART[i] + MLEN[i] / 2), y: 21, 'text-anchor': 'middle', class: 'strong' }, wideText() ? m : m[0]);
    });
    const knob = el(s, 'rect', { y: 1, width: 12, height: 32, rx: 6, fill: C.ink, stroke: C.card, 'stroke-width': 2 });

    return { mark: (d) => knob.setAttribute('x', String(Math.max(0, Math.min(w - 12, x(d + 0.5) - 6)))), from: 0, to: w };
}

// ---- between the frosts -----------------------------------------------------------------------------------------------------------------
export function drawFrost(host: HTMLElement, g: Garden): Dated {
    const row = wideText() ? 26 : 22;
    const [L, R, top] = [42, 6, 14];
    const foot = top + g.years.length * row;
    const { s, w } = svgIn(host, foot + 26, `Nights with frost risk in ${g.name}, by year. The figures are in the table below.`);
    const x = (d: number) => L + (d / 366) * (w - L - R);
    const night = Math.max(1.3, (w - L - R) / 366 - 0.4);
    g.years.forEach((q, i) => {
        const y = top + i * row;
        const [a, b] = [x(q.spring + 1), x(q.fall)];
        const n = between(q);
        el(s, 'text', { x: 0, y: y + row / 2 + 4 }, q.y);
        el(s, 'rect', { x: a, y: y + 4, width: Math.max(1, b - a), height: row - 8, rx: 5, fill: INK.grow });
        el(
            s,
            'text',
            { x: (a + b) / 2, y: y + row / 2 + 4, 'text-anchor': 'middle', class: 'garden-days' },
            n >= 365 ? 'no frost risk all year' : wideText() ? `${n} days` : n,
        );
        for (const [slot, hard] of q.nights)
            el(s, 'rect', { x: x(slot), y: y + 3, width: night, height: row - 6, fill: hard ? INK.hard : INK.frost });
    });
    months(s, x, foot + 20);

    return { mark: dateLine(s, x, 6, foot + 2), from: L, to: w - R };
}

// ---- what to sow ------------------------------------------------------------------------------------------------------------------------
export function drawSow(host: HTMLElement, g: Garden): Dated {
    const wide = wideText();
    const [L, R, row, head] = [wide ? 122 : 92, wide ? 96 : 58, wide ? 24 : 23, 26];
    const h = 10 + 2 * head + CROPS.length * row + 24;
    const { s, w } = svgIn(host, h, `Sowing times in ${g.name}. The dates are in the table below.`);
    const x = (d: number) => L + (d / 366) * (w - L - R);
    const ink: Partial<Record<Sowing, string>> = { best: INK.best, fair: INK.fair, frost: INK.cold, hot: INK.hot };
    let y = 10;
    const ends = CROPS.map((c, i) => {
        if (!i || (c.need && !CROPS[i - 1].need)) {
            el(s, 'text', { x: 0, y: y + 16, class: 'strong' }, c.need ? 'Killed by frost' : 'Take a light frost');
            if (!wide) el(s, 'text', { x: w, y: y + 16, 'text-anchor': 'end' }, 'comes up in');
            y += head;
        }
        el(s, 'text', { x: 0, y: y + row / 2 + 4 }, c.name);
        el(s, 'rect', { x: L, y: y + 3, width: w - L - R, height: row - 6, rx: 4, fill: '#F1EBDD' });
        for (const run of sowingRuns(g, c)) {
            const fill = ink[run.is];
            if (fill) el(s, 'rect', { x: x(run.from), y: y + 3, width: x(run.to + 1) - x(run.from), height: row - 6, fill });
        }
        const end = el(s, 'text', { x: w - R + 10, y: y + row / 2 + 4 });
        y += row;

        return end;
    });
    months(s, x, h - 6);
    const line = dateLine(s, x, 10 + head - 4, y + 2);

    return {
        mark: (d) => {
            line(d);
            CROPS.forEach((c, i) => {
                const { text, can } = rowWords(g, c, d, wide);
                ends[i].textContent = text;
                ends[i].setAttribute('class', can ? 'strong' : '');
            });
        },
        from: L,
        to: w - R,
    };
}

// ---- how much water ---------------------------------------------------------------------------------------------------------------------
export function drawWater(host: HTMLElement, g: Garden, water: Water): Dated {
    const [L, R, top, foot] = [52, 6, 16, 26];
    const label = `Gallons a week that ${whole(water.area)} square feet of ${water.plant.words} use in ${g.name}, and what rain gives. The figures are in the table below.`;
    const { s, w, h } = svgIn(host, wideText() ? 270 : 220, label);
    const max = Math.max(...water.use, ...water.rain) * 1.08;
    const x = (d: number) => L + (d / 366) * (w - L - R);
    const y = (v: number) => top + (1 - v / max) * (h - top - foot);
    const power = 10 ** Math.floor(Math.log10(max / 4));
    const step = [1, 2, 2.5, 5, 10].map((k) => k * power).find((k) => k >= max / 4) ?? 10 * power;
    gridLines(s, L, w - R, y, steps(0, max, step), whole);
    const points = (a: number[]) => a.map((v, d) => `${x(d + 0.5).toFixed(1)} ${y(v).toFixed(1)}`).join('L');
    el(s, 'path', { d: `M${x(0.5)} ${y(0)}L${points(water.rain)}L${x(365.5)} ${y(0)}Z`, fill: INK.rain });
    el(s, 'path', { d: `M${points(water.use)}`, fill: 'none', stroke: C.warm, 'stroke-width': 2.6, 'stroke-linejoin': 'round' });
    months(s, x, h - 6);
    const line = dateLine(s, x, top - 8, y(0));
    const dot = el(s, 'circle', { r: 6, fill: C.warm, stroke: C.card, 'stroke-width': 2 });

    return {
        mark: (d) => {
            line(d);
            dot.setAttribute('cx', String(x(d + 0.5)));
            dot.setAttribute('cy', String(y(water.use[d])));
        },
        from: L,
        to: w - R,
    };
}
export function drawSoak(host: HTMLElement, g: Garden): Mark {
    const days = soaking(g);
    const label = `Days a soaking lasts in ${g.name}: ${days.map((v, m) => `${MONTHS[m]} ${soakDays(v)}`).join(', ')}`;
    const { s, w, h } = svgIn(host, wideText() ? 262 : 190, label);
    const [top, foot] = [24, 26];
    const max = Math.max(...days);
    const col = w / 12;
    const bars = days.map((v, m) => {
        const tall = (v / max) * (h - top - foot);
        const bar = el(s, 'path', { d: cap(m * col + 2, h - foot - tall, col - 4, tall, 4) });
        el(s, 'text', { x: (m + 0.5) * col, y: h - foot - tall - 6, 'text-anchor': 'middle', class: 'strong' }, soakDays(v));
        el(s, 'text', { x: (m + 0.5) * col, y: h - 7, 'text-anchor': 'middle' }, w > 330 ? M[m] : M[m][0]);

        return bar;
    });

    return (d) => bars.forEach((b, m) => b.setAttribute('fill', m === monthOf(d) ? INK.winter : '#A9C4DF'));
}

// ---- fruit trees ------------------------------------------------------------------------------------------------------------------------
export function drawFruit(host: HTMLElement, g: Garden) {
    const wide = wideText();
    const hours = [...g.winters].sort((a, b) => a - b);
    const [lo, hi] = [hours[0], hours[hours.length - 1]];
    const [L, R, row, top] = [wide ? 150 : 8, wide ? 236 : 8, wide ? 34 : 50, 46];
    const h = top + FRUITS.length * row + 26;
    const ten = (v: number) => whole(Math.round(v / 10) * 10);
    const needs = FRUITS.map((f) => `${f.name} ${whole(f.from)} to ${whole(f.to)}, ${coldWords(g, f, true)}`).join('; ');
    const { s, w } = svgIn(
        host,
        h,
        `Hours below 45 degrees in ${hours.length} winters in ${g.name}: ${ten(lo)} to ${ten(hi)}. What fruit trees need: ${needs}`,
    );
    const max = Math.max(1600, Math.ceil(hi / 200) * 200);
    const x = (v: number) => L + (v / max) * (w - L - R);
    el(s, 'rect', { x: x(lo), y: 22, width: Math.max(2, x(hi) - x(lo)), height: h - 48, fill: '#DCE7F1' });
    for (const v of steps(0, max, max > 1800 ? 500 : 400)) {
        el(s, 'line', { x1: x(v), x2: x(v), y1: 34, y2: h - 26, stroke: C.grid });
        el(s, 'text', { x: x(v), y: h - 7, 'text-anchor': v === 0 && !wide ? 'start' : 'middle' }, whole(v));
    }
    if (wide) el(s, 'text', { x: 0, y: 32, class: 'strong' }, 'Winters here');
    const middle = Math.max(100, Math.min(w - 100, (x(lo) + x(hi)) / 2));
    el(s, 'text', { x: middle, y: 14, 'text-anchor': 'middle', class: 'strong' }, `${hours.length} winters: ${ten(lo)} to ${ten(hi)} hours`);
    for (const v of hours) el(s, 'circle', { cx: x(v), cy: 28, r: 5, fill: INK.winter, stroke: C.card, 'stroke-width': 1.5 });
    const ink: Record<Cold, string> = { all: INK.best, most: '#7FA46F', some: '#D9A441', none: '#B9AF9E' };
    FRUITS.forEach((f, i) => {
        const y = top + i * row;
        const mid = y + (wide ? row / 2 : 32);
        const text = wide ? mid + 4 : y + 16;
        el(s, 'text', { x: 0, y: text, class: 'strong halo' }, f.name);
        el(s, 'rect', { x: x(f.from), y: mid - 6, width: x(f.to) - x(f.from), height: 12, rx: 6, fill: ink[coldFor(g, f).is] });
        el(s, 'text', { x: w, y: text, 'text-anchor': 'end' }, coldWords(g, f, wide));
    });
}

// ---- the ground -------------------------------------------------------------------------------------------------------------------------
export interface GroundScale {
    name: string;
    get: (t: GroundMarks) => number;
    show: (v: number) => string;
    ends: [number, number];
    at: Array<[number, string]>;
}
export const GROUND_SCALES: GroundScale[] = [
    {
        name: 'Acid or alkaline (pH)',
        get: (t) => t.ph,
        show: (v) => v.toFixed(1),
        ends: [5.5, 8.9],
        at: [
            [6, '6 acid'],
            [7, '7 neutral'],
            [8, '8 alkaline'],
        ],
    },
    {
        name: 'Water a foot of soil can hold for plants, inches',
        get: (t) => t.holds,
        show: (v) => v.toFixed(1),
        ends: [0.6, 1.6],
        at: [
            [0.8, '0.8'],
            [1.2, '1.2'],
            [1.6, '1.6'],
        ],
    },
    {
        name: 'Organic matter',
        get: (t) => t.om,
        show: (v) => `${v.toFixed(1)}%`,
        ends: [0, 7],
        at: [
            [0, '0'],
            [2, '2%'],
            [4, '4%'],
            [6, '6%'],
        ],
    },
    {
        name: 'Land where a layer stops roots within 40 inches',
        get: (t) => t.stop,
        show: percent,
        ends: [0, 0.8],
        at: [
            [0, '0'],
            [0.4, '40%'],
            [0.8, '80%'],
        ],
    },
];
/** One line from low to high, with a pale mark for each of the 36 towns and a dot for this one. */
export function drawGroundScale(host: HTMLElement, g: Garden, scale: GroundScale) {
    const [L, y] = [9, 32];
    const v = scale.get(g.ground);
    const { s, w } = svgIn(host, 64, `${scale.name}: ${g.name} ${scale.show(v)}`);
    const [a, b] = scale.ends;
    const x = (n: number) => L + ((Math.max(a, Math.min(b, n)) - a) / (b - a)) * (w - 2 * L);
    el(s, 'line', { x1: L, x2: w - L, y1: y, y2: y, stroke: '#D9C7A3', 'stroke-width': 2, 'stroke-linecap': 'round' });
    for (const t of g.grounds) {
        const at = x(scale.get(t));
        el(s, 'line', { x1: at, x2: at, y1: y - 6, y2: y + 6, stroke: '#BFAF90', 'stroke-width': 1.5 });
    }
    for (const [n, words] of scale.at) {
        const at = x(n);
        el(s, 'text', { x: at, y: y + 26, 'text-anchor': at < 24 ? 'start' : at > w - 24 ? 'end' : 'middle' }, words);
    }
    const half = (`${g.name} ${scale.show(v)}`.length * 6.9) / 2;
    const text = el(s, 'text', { x: Math.max(half, Math.min(w - half, x(v))), y: 14, 'text-anchor': 'middle' });
    el(text, 'tspan', {}, `${g.name} `);
    el(text, 'tspan', { class: 'compare-value' }, scale.show(v));
    el(s, 'circle', { cx: x(v), cy: y, r: 7, fill: INK.grow, stroke: C.card, 'stroke-width': 2 });
}
