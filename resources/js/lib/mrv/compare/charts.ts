/** The drawings on Compare Towns. The figures come from ./model.ts and the sentences from ./words.ts. */
import { deg, known, M, MLEN, MONTHS, MSTART, slotShort, type Town } from '../town/days';
import { C, cap, el, gridLines, hideTip, hit, onKeys, onScreen, showTip, steps, svgIn, track, wideText, type At, type Swatched } from '../town/svg';
import { HEAT, inkOn, weekdayOf, wet, type ValleyTown, type Week } from '../valley/model';
import {
    daysOf,
    endsOf,
    gapsOf,
    layLabels,
    narrowest,
    sevenDays,
    spanDays,
    warmAs,
    widest,
    yearValues,
    type Apart,
    type Placed,
    type Scale,
    type Side,
    type Window,
    type YearMeasure,
} from './model';
import { byDate, dayWords, sharedDates, showYear } from './words';

const line = (points: Array<[number, number]>) => {
    let d = '';
    let pen = false;
    for (const [x, y] of points) {
        if (Number.isNaN(y)) pen = false;
        else {
            d += `${pen ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`;
            pen = true;
        }
    }

    return d;
};

// ---- in an average year ---------------------------------------------------------------------------------------------------------------
export function drawScale(host: HTMLElement, scale: Scale, who: Placed[], all: ValleyTown[]) {
    const label = (t: Placed) => `${t.name} ${scale.show(scale.get(t))}`;
    const width = Math.max(260, Math.round(host.clientWidth));
    const [a, b] = endsOf(scale, all);
    const L = 9;
    const x = (v: number) => L + ((v - a) / (b - a)) * (width - 2 * L);
    const letter = wideText() ? 6.8 : 6.3;
    const labels = layLabels(
        who.map((t) => ({ x: x(scale.get(t)), w: label(t).length * letter + 6 })),
        width,
    );
    const y = (Math.max(...labels.map((l) => l.row)) + 1) * 17 + 14;
    const { s } = svgIn(host, y + 32, `${scale.name}: ${who.map(label).join(', ')}`);
    el(s, 'line', { x1: L, x2: width - L, y1: y, y2: y, stroke: '#D9C7A3', 'stroke-width': 2, 'stroke-linecap': 'round' });
    for (const t of all.filter((q) => known(scale.get(q))))
        el(s, 'line', { x1: x(scale.get(t)), x2: x(scale.get(t)), y1: y - 6, y2: y + 6, stroke: '#BFAF90', 'stroke-width': 1.5 });
    for (const v of steps(Math.ceil(a / scale.step) * scale.step, b, scale.step)) {
        const at = x(v);
        el(
            s,
            'text',
            { x: at, y: y + 26, 'text-anchor': at < 14 ? 'start' : at > width - 16 ? 'end' : 'middle' },
            scale.show(a).endsWith('°') ? deg(v) : v,
        );
    }
    labels.forEach((l, i) => {
        if (l.row)
            el(s, 'line', {
                x1: x(scale.get(who[i])),
                x2: x(scale.get(who[i])),
                y1: y - 10 - l.row * 17,
                y2: y - 8,
                stroke: who[i].ink,
                'stroke-width': 1.2,
            });
    });
    who.forEach((t, i) => {
        const l = labels[i];
        const text = el(s, 'text', {
            x: l.left + (label(t).length * letter + 6) / 2,
            y: y - 14 - l.row * 17,
            'text-anchor': 'middle',
            class: 'halo',
        });
        el(text, 'tspan', {}, `${t.name} `);
        el(text, 'tspan', { class: 'compare-value' }, scale.show(scale.get(t)));
        // Two towns at one place: the first is drawn wider, so that both show.
        const over = who.slice(i + 1).filter((q) => Math.abs(x(scale.get(q)) - x(scale.get(t))) < 4).length;
        el(s, 'circle', { cx: x(scale.get(t)), cy: y, r: 7 + 4 * over, fill: t.ink, stroke: C.card, 'stroke-width': 2 });
    });
}

// ---- through the year -----------------------------------------------------------------------------------------------------------------
export function drawThrough(host: HTMLElement, sides: Side[], m: YearMeasure) {
    const wide = wideText();
    const h = wide ? 340 : 260;
    const { s, w } = svgIn(host, h);
    const values = sides.map((t) => yearValues(t.town, m));
    const temp = byDate(m);
    const show = showYear(m);
    const [L, R, top, foot] = [40, 10, 14, 26];
    const all = values.flat();
    const a = temp ? Math.floor((Math.min(...all) - 3) / 10) * 10 : 0;
    const peak = Math.max(...all);
    const step = temp ? (peak - a > 60 ? 20 : 10) : peak > 20 ? 10 : peak > 8 ? 5 : peak > 3 ? 1 : 0.5;
    const b = Math.max(a + step, Math.ceil((peak + (temp ? 2 : 0)) / (temp ? 10 : step)) * (temp ? 10 : step));
    const y = (v: number) => top + ((b - v) / (b - a)) * (h - top - foot);
    const x = (d: number) => L + (d / 366) * (w - L - R);
    gridLines(s, L, w - R, y, steps(Math.ceil(a / step) * step, b, step), (v) => (temp ? deg(v) : v));
    M.forEach((name, i) => el(s, 'text', { x: x(MSTART[i] + MLEN[i] / 2), y: h - 7, 'text-anchor': 'middle' }, wide ? name : name[0]));

    const n = temp ? 366 : 12;
    let mark: (i: number | null) => void;
    if (temp) {
        const at = (i: number) => x(i + 0.5);
        if (32 > a && 32 < b) {
            el(s, 'line', { x1: L, x2: w - R, y1: y(32), y2: y(32), stroke: C.cool, 'stroke-dasharray': '3 4' });
            el(s, 'text', { x: w - R, y: y(32) - 5, 'text-anchor': 'end' }, 'Freezing');
        }
        const gaps = gapsOf(values);
        if (sides.length === 2) {
            // The space between the lines takes the color of the warmer town.
            const [p, q] = values;
            for (let i = 0; i < 366; ) {
                let j = i;
                while (j + 1 < 366 && gaps[j + 1].up === gaps[i].up) j++;
                const run = Array.from({ length: Math.min(366, j + 2) - i }, (_, k) => i + k);
                const edge = (v: number[], days: number[]) => days.map((k) => `${at(k).toFixed(1)} ${y(v[k]).toFixed(1)}`).join('L');
                el(s, 'path', { d: `M${edge(p, run)}L${edge(q, [...run].reverse())}Z`, fill: sides[gaps[i].up].ink, opacity: 0.12 });
                i = j + 1;
            }
        }
        values.forEach((v, k) =>
            el(s, 'path', {
                d: line(v.map((u, i): [number, number] => [at(i), y(u)])),
                fill: 'none',
                stroke: sides[k].ink,
                'stroke-width': 2.5,
                'stroke-linejoin': 'round',
            }),
        );
        for (const g of [widest(gaps), narrowest(gaps)]) {
            const [y1, y2] = [y(values[g.up][g.i]) + 4, y(values[g.down][g.i]) - 4];
            if (g.d < 4 || y2 - y1 < 18) continue;
            const c = at(g.i);
            const left = c > w - 60;
            el(s, 'path', { d: `M${c - 4} ${y1}h8M${c} ${y1}V${y2}M${c - 4} ${y2}h8`, stroke: C.ink, 'stroke-width': 1.4, fill: 'none' });
            el(s, 'text', { x: c + (left ? -7 : 7), y: (y1 + y2) / 2 + 4, 'text-anchor': left ? 'end' : 'start', class: 'strong halo' }, deg(g.d));
        }
        const rule = el(s, 'line', { y1: top, y2: h - foot, stroke: C.ink, visibility: 'hidden' });
        const dots = sides.map((t) => el(s, 'circle', { r: 5, fill: t.ink, stroke: C.card, 'stroke-width': 2, visibility: 'hidden' }));
        mark = (i) => {
            for (const e of [rule, ...dots]) e.setAttribute('visibility', i === null ? 'hidden' : 'visible');
            if (i === null) return;
            rule.setAttribute('x1', String(at(i)));
            rule.setAttribute('x2', String(at(i)));
            dots.forEach((d, k) => {
                d.setAttribute('cx', String(at(i)));
                d.setAttribute('cy', String(y(values[k][i])));
            });
        };
    } else {
        const slot = (w - L - R) / 12;
        const bar = Math.min(26, (slot * (wide ? 0.68 : 0.8)) / sides.length);
        const ground = el(s, 'rect', { y: top, width: slot, height: h - top - foot, fill: '#F4EBD9', opacity: 0.7, visibility: 'hidden' });
        s.prepend(ground);
        for (let i = 0; i < 12; i++) {
            sides.forEach((t, k) => {
                const tall = y(0) - y(values[k][i]);
                if (tall > 0.4)
                    el(s, 'path', { d: cap(L + slot * (i + 0.5) + (k - sides.length / 2) * bar + 1, y(values[k][i]), bar - 2, tall), fill: t.ink });
            });
        }
        mark = (i) => {
            ground.setAttribute('visibility', i === null ? 'hidden' : 'visible');
            if (i !== null) ground.setAttribute('x', String(L + slot * i));
        };
    }

    const read = (i: number, at: At) => {
        mark(i);
        const lines = sides.map((t, k) => ({ v: values[k][i], ink: t.ink, text: `${t.name} ${show(values[k][i])}` })).sort((p, q) => q.v - p.v);
        showTip(at, temp ? slotShort(i) : `${MONTHS[i]}, ${m === 'rain' ? 'inches' : 'days'}`, lines);
    };
    let now = temp ? MSTART[6] + 14 : 6;
    track(s, (p) => {
        if (!p) return mark(null);
        now = Math.max(0, Math.min(n - 1, Math.floor(((p.x - L) / (w - L - R)) * n)));
        read(now, p.at);
    });
    onKeys(
        host,
        (key) => {
            const by = ({ ArrowRight: 1, ArrowLeft: -1 } as Record<string, number>)[key];
            if (!by) return false;
            now = (now + by * (temp ? 7 : 1) + n) % n;
            read(now, onScreen(s, L + ((now + 0.5) / n) * (w - L - R)));
            return true;
        },
        () => mark(null),
    );
}

// ---- when one is as warm as the other ----------------------------------------------------------------------------------------------------
/** The usual high through the year for each town, the one with the date first. Gives back a way to move the date. */
export function drawAlike(host: HTMLElement, sides: Side[], from: number, slot: number, pick: (slot: number) => void): (slot: number) => void {
    const wide = wideText();
    const me = sides[from];
    const rows = [me, ...sides.filter((s) => s !== me)];
    const [H, G, top] = [wide ? 46 : 40, wide ? 74 : 64, 58];
    const { s, w } = svgIn(host, top + rows.length * H + (rows.length - 1) * G + 6);
    s.removeAttribute('aria-hidden'); // the date is a slider within the drawing
    const x = (d: number) => (d / 366) * w;
    const y = (k: number) => top + k * (H + G);
    const defs = el(s, 'defs');
    const id = `alike-${rows.map((r) => r.id).join('-')}`;
    const words: Array<{ row: number; x: number; e: SVGTextElement }> = [];
    rows.forEach((t, k) => {
        const g = el(defs, 'linearGradient', { id: `${id}-${k}` });
        for (let d = 0; d <= 366; d += 6) el(g, 'stop', { offset: d / 366, 'stop-color': HEAT(t.town.uHi[Math.min(365, d)]) });
        el(s, 'rect', { x: 0, y: y(k), width: w, height: H, rx: 8, fill: `url(#${id}-${k})`, ...(k ? {} : { class: 'compare-first' }) });
        M.forEach((name, i) => {
            const v = t.town.uHi[MSTART[i] + 14];
            const c = x(MSTART[i] + MLEN[i] / 2);
            const ink = `fill:${inkOn(HEAT(v))}`;
            words.push(
                {
                    row: k,
                    x: c,
                    e: el(
                        s,
                        'text',
                        { x: c, y: y(k) + H / 2 - 3, 'text-anchor': 'middle', class: 'compare-month', style: ink },
                        wide ? name : name[0],
                    ),
                },
                {
                    row: k,
                    x: c,
                    e: el(s, 'text', { x: c, y: y(k) + H / 2 + 13, 'text-anchor': 'middle', class: 'compare-month strong', style: ink }, deg(v)),
                },
            );
        });
        el(s, 'rect', { x: 0, y: y(k) - 19, width: 11, height: 11, rx: 3, fill: t.ink });
        el(s, 'text', { x: 16, y: y(k) - 9, class: 'strong halo' }, t.name);
    });

    const marks = el(s, 'g');
    const knob = el(s, 'g', {
        class: 'compare-knob',
        tabindex: 0,
        role: 'slider',
        'aria-label': `Date in ${me.name}`,
        'aria-valuemin': 0,
        'aria-valuemax': 365,
    });
    const move = (to: number) => {
        slot = to;
        const v = me.town.uHi[slot];
        const c = x(slot + 0.5);
        marks.replaceChildren();
        knob.replaceChildren();
        knob.setAttribute('aria-valuenow', String(slot));
        knob.setAttribute('aria-valuetext', `${slotShort(slot)}, usual high ${deg(v)}`);
        const cuts: Array<[number, number]> = [[0, c]];
        rows.slice(1).forEach((t, j) => {
            const row = j + 1;
            const [y0, y1] = [y(0) + H, y(row)];
            const when = warmAs(t.town.uHi, v);
            for (const [a, b] of when) {
                for (const shift of a < 0 ? [0, 366] : [0]) {
                    const [p, q] = [Math.max(0, x(a + shift)), Math.min(w, x(b + 1 + shift))];
                    if (q <= p) continue;
                    const middle = (p + q) / 2;
                    const size = Math.max(6, q - p);
                    // Lines join two strips; with more towns the boxes are enough.
                    if (rows.length === 2)
                        el(marks, 'path', {
                            d: `M${c} ${y0}C${c} ${(y0 + y1) / 2} ${middle} ${(y0 + y1) / 2} ${middle} ${y1 - 2}`,
                            fill: 'none',
                            stroke: C.ink,
                            'stroke-width': 1.6,
                            'stroke-linecap': 'round',
                        });
                    el(marks, 'rect', {
                        x: middle - size / 2,
                        y: y1 - 3,
                        width: size,
                        height: H + 6,
                        rx: 6,
                        fill: 'none',
                        stroke: C.ink,
                        'stroke-width': 2.4,
                    });
                    cuts.push([row, middle - size / 2], [row, middle + size / 2]);
                }
            }
            if (!when.length)
                el(
                    marks,
                    'text',
                    { x: w - 2, y: y1 - 9, 'text-anchor': 'end', class: 'halo' },
                    v > Math.max(...t.town.uHi) ? 'never that warm' : 'never that cool',
                );
        });
        // A month's figure that a mark would cut through is not shown.
        for (const t of words) t.e.style.opacity = cuts.some(([row, at]) => row === t.row && Math.abs(at - t.x) < (wide ? 18 : 12)) ? '0' : '1';

        const label = `${slotShort(slot)}: ${deg(v)}`;
        const size = label.length * 7.4 + 18;
        const left = Math.max(0, Math.min(w - size, c - size / 2));
        el(knob, 'rect', { x: left, y: 2, width: size, height: 26, rx: 13, fill: C.ink });
        el(knob, 'text', { x: left + size / 2, y: 19.5, 'text-anchor': 'middle', class: 'compare-date' }, label);
        el(knob, 'line', { x1: c, x2: c, y1: 28, y2: y(0) + H, stroke: C.ink, 'stroke-width': 2.4 });
        el(knob, 'rect', { x: c - 22, y: 0, width: 44, height: y(0) + H, fill: 'transparent' });
    };
    move(slot);

    const choose = (to: number) => {
        move(to);
        pick(to);
    };
    const under = (e: PointerEvent) => {
        const r = s.getBoundingClientRect();
        choose(Math.max(0, Math.min(365, Math.floor(((e.clientX - r.left) / r.width) * 366))));
    };
    let held = false;
    s.addEventListener('pointerdown', (e) => {
        if (e.button || e.clientY - s.getBoundingClientRect().top > y(0) + H + 4) return;
        held = true;
        s.setPointerCapture(e.pointerId);
        under(e);
    });
    s.addEventListener('pointermove', (e) => {
        if (held) under(e);
    });
    for (const end of ['pointerup', 'pointercancel'] as const) s.addEventListener(end, () => (held = false));
    knob.addEventListener('keydown', (e) => {
        const by = ({ ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1, PageDown: -30, PageUp: 30 } as Record<string, number>)[e.key];
        if (!by) return;
        e.preventDefault();
        choose((slot + by + 366) % 366);
    });

    return move;
}

// ---- this week ----------------------------------------------------------------------------------------------------------------------------
const WETNESS = wet(100);
export function drawWeek(host: HTMLElement, who: Placed[], week: Week) {
    const wide = wideText();
    const dates = sharedDates(who, week);
    const L = 20;
    const [top, tall] = [40, wide ? 250 : 210];
    const rows = top + tall + 26;
    const h = rows + who.length * 25 + 4;
    const { s, w } = svgIn(host, h, 'The forecast for each town, day by day. The table under it has the same numbers.');
    const col = (w - L) / dates.length;
    const at = (t: Placed, d: string) => week.at(t.id, d);
    const temps = who.flatMap((t) => dates.flatMap((d) => [at(t, d)?.hi, at(t, d)?.night])).filter((v): v is number => v != null);
    const [a, b] = [Math.min(...temps), Math.max(...temps)];
    const y = (v: number) => top + 16 + ((b - v) / (b - a || 1)) * (tall - 34);
    const bar = Math.min(16, (col * 0.6) / who.length);
    const pitch = Math.min(wide ? 40 : 23, (col * 0.86) / who.length);
    // On a phone there is room for figures with two towns only; the table has them all.
    const figures = wide || who.length === 2;
    if (32 > a && 32 < b) el(s, 'line', { x1: L, x2: w, y1: y(32), y2: y(32), stroke: C.cool, 'stroke-dasharray': '3 4' });
    dates.forEach((d, i) => {
        const c = L + col * (i + 0.5);
        if (i) el(s, 'line', { x1: L + col * i, x2: L + col * i, y1: 6, y2: h - 4, stroke: C.grid });
        el(s, 'text', { x: c, y: 15, 'text-anchor': 'middle', class: 'strong' }, d === week.from ? 'Today' : weekdayOf(d).slice(0, 3));
        el(s, 'text', { x: c, y: 31, 'text-anchor': 'middle' }, `${wide ? `${M[Number(d.slice(5, 7)) - 1]} ` : ''}${Number(d.slice(8))}`);
        who.forEach((t, k) => {
            const f = at(t, d);
            const hi = f?.hi as number;
            const lo = f?.night ?? null;
            const x = c + (k - (who.length - 1) / 2) * pitch;
            // A night past the end of the forecast leaves a dot for the high. A night can be warmer than the day before it.
            const [up, down] = lo === null ? [y(hi) - bar / 2, y(hi) + bar / 2] : [Math.min(y(hi), y(lo)), Math.max(y(hi), y(lo))];
            el(s, 'rect', { x: x - bar / 2, y: up, width: bar, height: Math.max(3, down - up), rx: bar / 2, fill: t.ink });
            if (figures) {
                el(s, 'text', { x, y: up - 6, 'text-anchor': 'middle', class: 'strong halo' }, deg(hi));
                if (lo !== null) el(s, 'text', { x, y: down + 15, 'text-anchor': 'middle', class: 'halo' }, deg(lo));
            }
            const color = WETNESS(f?.rain ?? 0);
            const box = Math.min(col - 6, 74);
            const ry = rows + k * 25;
            el(s, 'rect', { x: c - box / 2, y: ry, width: box, height: 21, rx: 5, fill: color });
            el(s, 'text', { x: c, y: ry + 15, 'text-anchor': 'middle', class: 'strong', style: `fill:${inkOn(color)}` }, `${f?.rain ?? 0}%`);
        });
        hit(
            s,
            { x: L + col * i, y: 0, width: col, height: h },
            d === week.from ? 'Today' : weekdayOf(d),
            who.map((t) => {
                const f = at(t, d);
                return {
                    ink: t.ink,
                    text: `${t.name} ${deg(f?.hi as number)}${f?.night == null ? '' : `, then ${deg(f.night)}`}; gusts to ${f?.gust ?? 0} mph`,
                };
            }),
        );
    });
    who.forEach((t, k) => el(s, 'rect', { x: 1, y: rows + k * 25 + 5, width: 11, height: 11, rx: 3, fill: t.ink }));
    el(s, 'text', { x: 0, y: rows - 7, class: 'strong halo' }, 'Chance of rain or snow');

    return 32 > a && 32 < b;
}

// ---- how often ------------------------------------------------------------------------------------------------------------------------------
export function drawApart(host: HTMLElement, a: Side, b: Side, x: Apart, label: string) {
    const h = 270;
    const { s, w } = svgIn(host, h, label);
    const [L, R, top, foot] = [34, 8, 34, 24];
    const to = x.from + x.bars.length * x.size;
    const most = Math.max(...x.bars);
    const step = most > 120 ? 50 : most > 50 ? 20 : most > 20 ? 10 : 5;
    const peak = Math.ceil(most / step) * step;
    const at = (v: number) => L + ((v - x.from) / (to - x.from)) * (w - L - R);
    const y = (v: number) => top + (1 - v / peak) * (h - top - foot);
    gridLines(s, L, w - R, y, steps(0, peak, step), (v) => v);
    x.bars.forEach((v, i) => {
        const from = x.from + i * x.size;
        const wide = at(from + x.size) - at(from);
        el(s, 'path', { d: cap(at(from) + 1, y(v), Math.max(1, wide - 2), y(0) - y(v)), fill: from < 0 ? a.ink : b.ink });
        const [near, far] = [Math.min(Math.abs(from), Math.abs(from + x.size)), Math.max(Math.abs(from), Math.abs(from + x.size))];
        const more = i === 0 || i === x.bars.length - 1 ? `${near}° or more` : `${near}° to ${far}°`;
        hit(s, { x: at(from), y: top, width: wide, height: h - top - foot }, `${(from < 0 ? a : b).name} ${more} warmer`, [
            v < 0.5 ? 'Less than one day a year' : `${Math.round(v)} ${Math.round(v) === 1 ? 'day' : 'days'} a year`,
        ]);
    });
    el(s, 'line', { x1: at(0), x2: at(0), y1: top - 4, y2: y(0), stroke: C.ink, 'stroke-width': 1.4 });
    const tick = to - x.from > 30 ? 10 : to - x.from > 14 ? 5 : 2;
    for (const v of steps(Math.ceil(x.from / tick) * tick, to, tick))
        el(s, 'text', { x: at(v), y: h - 7, 'text-anchor': at(v) > w - 14 ? 'end' : 'middle' }, Math.abs(v) < 1e-9 ? 'same' : `${Math.abs(v)}°`);
    el(s, 'path', { d: `M${at(x.low)} ${top - 10}v-6H${at(x.high)}v6`, fill: 'none', stroke: C.soft, 'stroke-width': 1.2 });
    el(
        s,
        'text',
        { x: Math.max(38, Math.min(w - 38, at((x.low + x.high) / 2))), y: top - 21, 'text-anchor': 'middle', class: 'strong' },
        '8 of 10 days',
    );
}

// ---- look back ------------------------------------------------------------------------------------------------------------------------------
export const averaged = (w: Window) => w.len > 200;
export function drawBack(host: HTMLElement, sides: Side[], span: Window, m: 'high' | 'low') {
    const wide = wideText();
    const h = wide ? 290 : 230;
    const { s, w } = svgIn(host, h);
    const key = m === 'high' ? 'hi' : 'lo';
    const days = spanDays(span);
    const n = daysOf(sides);
    const values = sides.map((t) => days.map((i) => (averaged(span) ? sevenDays(t.town[key], i, n) : t.town[key][i])));
    const all = values.flat().filter(known);
    if (!all.length) return;
    const [L, R, top, foot] = [40, 8, 12, 26];
    const a = Math.floor((Math.min(...all) - 2) / 10) * 10;
    const b = Math.ceil((Math.max(...all) + 1) / 10) * 10;
    const step = b - a > 50 ? 20 : 10;
    const x = (k: number) => L + (k / Math.max(1, days.length - 1)) * (w - L - R);
    const y = (v: number) => top + ((b - v) / (b - a)) * (h - top - foot);
    gridLines(s, L, w - R, y, steps(Math.ceil(a / step) * step, b, step), deg);
    const t0: Town = sides[0].town;
    let last = -99;
    days.forEach((i, k) => {
        const d = t0.days[i];
        const long = days.length > 40;
        if (long ? d.d !== 1 : (d.d !== 1 && d.d % 5) || d.d > 28) return;
        if (x(k) - last < 46 || x(k) > w - 18) return;
        last = x(k);
        el(s, 'text', { x: Math.max(L + 10, last), y: h - 7, 'text-anchor': 'middle' }, long ? M[d.m] : `${M[d.m]} ${d.d}`);
    });
    values.forEach((v, q) =>
        el(s, 'path', {
            d: line(v.map((u, k): [number, number] => [x(k), y(u)])),
            fill: 'none',
            stroke: sides[q].ink,
            'stroke-width': 2.2,
            'stroke-linejoin': 'round',
        }),
    );
    const rule = el(s, 'line', { y1: top, y2: h - foot, stroke: C.ink, visibility: 'hidden' });
    const read = (k: number, at: At) => {
        const i = days[k];
        rule.setAttribute('x1', String(x(k)));
        rule.setAttribute('x2', String(x(k)));
        rule.setAttribute('visibility', 'visible');
        const lines: Swatched[] = sides.map(({ town: t, ink, name }) => ({
            ink,
            text: known(t.hi[i])
                ? `${name} ${deg(t.hi[i])} and ${deg(t.lo[i])}${t.rain[i] >= 0.01 ? `, ${t.rain[i].toFixed(2)} in` : ''}`
                : `${name}: no data`,
        }));
        showTip(at, dayWords(t0, i), lines);
    };
    let now = days.length - 1;
    track(s, (p) => {
        if (!p) return rule.setAttribute('visibility', 'hidden');
        now = Math.max(0, Math.min(days.length - 1, Math.round(((p.x - L) / (w - L - R)) * (days.length - 1))));
        read(now, p.at);
    });
    onKeys(
        host,
        (pressed) => {
            const by = ({ ArrowRight: 1, ArrowLeft: -1 } as Record<string, number>)[pressed];
            if (!by) return false;
            now = Math.max(0, Math.min(days.length - 1, now + by));
            read(now, onScreen(s, x(now)));
            return true;
        },
        () => {
            rule.setAttribute('visibility', 'hidden');
            hideTip();
        },
    );
}
