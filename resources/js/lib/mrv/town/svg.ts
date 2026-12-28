/** Drawing helpers for the charts of Weather by Town: SVG elements, the box that follows the pointer, and pointing by hand or key. */
export const C = {
    warm: '#C1592F',
    cool: '#2A6FB0',
    calm: '#A79C8A',
    band: '#F0E6D2',
    grid: '#EBE3D3',
    ink: '#2E2A26',
    soft: '#55504A',
    card: '#FFFDF9',
    gold: '#B8860B',
    ground: '#F1EADB',
    wind: ['#7FBFB6', '#2F9488', '#0B5A52'],
};
export const wideText = () => window.innerWidth > 640;

const NS = 'http://www.w3.org/2000/svg';
type Attrs = Record<string, string | number>;
export function el<K extends keyof SVGElementTagNameMap>(
    parent: Element,
    tag: K,
    attrs: Attrs = {},
    text?: string | number,
): SVGElementTagNameMap[K] {
    const e = document.createElementNS(NS, tag);
    for (const k in attrs) e.setAttribute(k, String(attrs[k]));
    if (text !== undefined) e.textContent = String(text);
    parent.appendChild(e);
    return e;
}
/** An empty drawing as wide as its box, in place of the one before. */
export function svgIn(host: HTMLElement, h: number, label?: string) {
    const w = Math.max(260, Math.round(host.clientWidth));
    const s = document.createElementNS(NS, 'svg');
    s.setAttribute('viewBox', `0 0 ${w} ${h}`);
    s.setAttribute('height', String(h));
    if (label) {
        s.setAttribute('role', 'img');
        s.setAttribute('aria-label', label);
    } else s.setAttribute('aria-hidden', 'true');
    host.replaceChildren(s);
    return { s, w, h };
}
/** A column with its two top corners rounded. */
export function cap(x: number, y: number, w: number, h: number, r = 3): string {
    const c = Math.min(r, w / 2, h);
    return `M${x},${y + h}V${y + c}Q${x},${y} ${x + c},${y}H${x + w - c}Q${x + w},${y} ${x + w},${y + c}V${y + h}Z`;
}
/** Bars of one stack from the foot up: the top one rounded, a gap of the card's color between them. */
export function stack(parent: Element, cx: number, cw: number, y: (v: number) => number, parts: Array<{ v: number; fill: string }>): number {
    let sum = 0;
    parts.forEach((p, k) => {
        const y0 = y(sum);
        sum += p.v;
        const last = k === parts.length - 1;
        const y1 = y(sum) + (last ? 0 : 2);
        const h = Math.max(0.5, y0 - y1);
        el(parent, 'path', { d: last ? cap(cx - cw / 2, y1, cw, h, 4) : `M${cx - cw / 2},${y1}h${cw}v${h}h${-cw}Z`, fill: p.fill });
    });
    return sum;
}
export function mix(a: string, b: string, t: number): string {
    const p = (h: string) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
    const [x, y] = [p(a), p(b)];
    return `rgb(${x.map((v, i) => Math.round(v + (y[i] - v) * Math.max(0, Math.min(1, t)))).join(',')})`;
}
/** Lines across the chart with their values at the left. */
export function gridLines(
    s: SVGElement,
    from: number,
    to: number,
    y: (v: number) => number,
    values: number[],
    label: (v: number) => string | number,
) {
    for (const v of values) {
        el(s, 'line', { x1: from, x2: to, y1: y(v), y2: y(v), stroke: C.grid });
        el(s, 'text', { x: from - 8, y: y(v) + 4, 'text-anchor': 'end' }, label(v));
    }
}
export const steps = (from: number, to: number, by: number) =>
    Array.from({ length: Math.floor((to - from) / by + 1e-9) + 1 }, (_, k) => from + k * by);

// ---- the box that follows the pointer (one for the page; components/mrv/town/parts.tsx puts it there) ---------------------------------------
export interface At {
    x: number;
    y: number;
}
let tip: HTMLElement | null = null;
export const setTip = (e: HTMLElement | null) => {
    tip = e;
};
export function hideTip() {
    if (tip) tip.hidden = true;
}
/** A line of the box with the color of what it is about. */
export type Swatched = { ink: string; text: string };
export function showTip(at: At, title: string, lines: Array<string | Swatched>) {
    if (!tip) return;
    const b = document.createElement('b');
    b.textContent = title;
    tip.replaceChildren(
        b,
        ...lines.filter(Boolean).map((l, i) => {
            const p = document.createElement('div');
            if (typeof l === 'string') {
                if (i === 0) p.className = 'big';
                p.textContent = l;
            } else {
                const c = document.createElement('i');
                c.style.background = l.ink;
                p.append(c, l.text);
            }
            return p;
        }),
    );
    tip.hidden = false;
    const r = tip.getBoundingClientRect();
    const x = at.x + 16 + r.width > window.innerWidth - 8 ? at.x - r.width - 16 : at.x + 16;
    tip.style.left = `${Math.max(8, x)}px`;
    tip.style.top = `${Math.max(8, Math.min(window.innerHeight - r.height - 8, at.y - r.height - 14))}px`;
}

const here = (e: PointerEvent): At => ({ x: e.clientX, y: e.clientY });
/** A see-through box over one part of a chart that says something when pointed at. A touch leaves the words up. */
export function hit(parent: Element, box: { x: number; y: number; width: number; height: number }, title: string, lines: Array<string | Swatched>) {
    const r = el(parent, 'rect', { ...box, fill: 'transparent' });
    const show = (e: PointerEvent) => showTip(here(e), title, lines);
    r.addEventListener('pointermove', show);
    r.addEventListener('pointerdown', show);
    r.addEventListener('pointerleave', (e) => {
        if (e.pointerType !== 'touch') hideTip();
    });
}
/** Pointing anywhere on a chart, in the chart's own units; `null` when the pointer leaves. */
export function track(s: SVGSVGElement, move: (p: { x: number; y: number; at: At } | null) => void) {
    const over = (e: PointerEvent) => {
        const r = s.getBoundingClientRect();
        const v = s.viewBox.baseVal;
        move({ x: (e.clientX - r.left) * (v.width / r.width), y: (e.clientY - r.top) * (v.height / r.height), at: here(e) });
    };
    s.addEventListener('pointermove', over);
    s.addEventListener('pointerdown', over);
    s.addEventListener('pointerleave', (e) => {
        if (e.pointerType === 'touch') return;
        move(null);
        hideTip();
    });
}
/** Where a place on a chart is in the window, for words shown by key. */
export function onScreen(s: SVGSVGElement, x: number, y = 60): At {
    const r = s.getBoundingClientRect();
    return { x: r.left + (x * r.width) / s.viewBox.baseVal.width, y: r.top + y };
}
/** Left and right by a day, Page Up and Page Down by thirty. */
export const KEYS: Record<string, number> = { ArrowRight: 1, ArrowLeft: -1, PageDown: 30, PageUp: -30 };
export function onKeys(host: HTMLElement, step: (key: string) => boolean, leave: () => void) {
    host.onkeydown = (e) => {
        if (step(e.key)) e.preventDefault();
    };
    host.onblur = () => {
        leave();
        hideTip();
    };
}
