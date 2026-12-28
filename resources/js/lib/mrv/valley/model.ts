/**
 * The figures behind the Overview, "Weather across the valley": the 36 towns as the server sums them up (App\Support\Weather\
 * ValleySummary), this week's forecast for each, and the measures that the map and the height chart share.
 */
import { fetchJson, MRV_API_BASE, type FetchLike } from '../api';
import { deg, MONTHS, WEEKDAYS } from '../town/days';
import { forecastDays, type TownNow } from '../town/now';

export type Group = 'desert' | 'mountain' | 'south';
export const GROUPS: Array<[Group, string]> = [
    ['desert', 'High desert'],
    ['mountain', 'Mountains'],
    ['south', 'South of the mountains'],
];

export interface ValleyTown {
    id: number;
    name: string;
    lat: number;
    lon: number;
    /** Feet above sea level. */
    ft: number;
    group: Group;
    /** By month: the usual high and low, inches of rain, and days with a gust of 30 mph or more. */
    hi: number[];
    lo: number[];
    rain: number[];
    gust: number[];
    /** In a year: days of 100° or more, nights of 32° or less, inches of rain, days with a gust of 40 mph or more. */
    hot: number;
    cold: number;
    inches: number;
    windy: number;
    /** Null where cloud cover is not known. */
    clear: number | null;
}
export type RecordKind = 'hot' | 'cold' | 'wet' | 'gust';
export interface Valley {
    /** "2017 to 2025": the years behind what is usual. */
    span: string;
    last: string;
    towns: ValleyTown[];
    /** "2026-03": degrees above or below the usual for the month, averaged over the towns. */
    months: Record<string, number>;
    records: Partial<Record<RecordKind, { v: number; date: string; towns: string[] }>>;
}
export const fetchValley = (fetchImpl?: FetchLike) => fetchJson<Valley>(`${MRV_API_BASE}/valley`, fetchImpl);

type Period = NonNullable<TownNow['forecast']>[number] & { wind?: number };
export interface WeekAnswer {
    /** The date in the valley when it was read; `usual` starts there, with the high and low of each day. */
    from: string;
    towns: Record<string, { forecast: Period[] | null; usual: Array<[number | null, number | null]> }>;
    /** Null when the Weather Service could not be asked, which is not the same as no alerts. */
    alerts: Array<{ event: string; towns: number[] }> | null;
}
export const fetchWeek = (fetchImpl?: FetchLike) => fetchJson<WeekAnswer>(`${MRV_API_BASE}/valley/week`, fetchImpl);

// ---- the week -------------------------------------------------------------------------------------------------------------------
export interface WeekDay {
    hi: number | null;
    usual: number | null;
    /** The low of the night that follows. */
    night: number | null;
    rain: number | null;
    gust: number | null;
}
export interface Week {
    from: string;
    /** The dates for which most towns have a high, and those for which most have a night. */
    days: string[];
    nights: string[];
    at: (id: number, date: string) => WeekDay | undefined;
}
/** Null when fewer than half of the towns have a forecast. */
export function makeWeek(answer: WeekAnswer, towns: ValleyTown[]): Week | null {
    const by = new Map<string, WeekDay>();
    const days = new Map<string, number>();
    const nights = new Map<string, number>();
    const dayOf = (id: number, date: string) => {
        const key = `${id} ${date}`;
        const d = by.get(key) ?? { hi: null, usual: null, night: null, rain: null, gust: null };
        by.set(key, d);

        return d;
    };
    const step = (iso: string, n: number) => new Date(Date.parse(`${iso}T12:00:00Z`) + n * 864e5).toISOString().slice(0, 10);
    const dates = Array.from({ length: 9 }, (_, n) => step(answer.from, n));
    let have = 0;
    for (const t of towns) {
        const mine = answer.towns[t.id];
        if (!mine?.forecast) continue;
        have++;
        // By date as on Weather by Town, so the two pages agree; without a gust in the forecast, its strongest wind.
        for (const f of forecastDays(mine.forecast.map((p) => ({ ...p, gust: Math.max(p.gust, p.wind ?? 0) })))) {
            const date = `${f.y}-${String(f.m + 1).padStart(2, '0')}-${String(f.d).padStart(2, '0')}`;
            Object.assign(dayOf(t.id, date), { hi: f.hi, rain: f.rain, gust: f.gust, usual: mine.usual[dates.indexOf(date)]?.[0] ?? null });
            days.set(date, (days.get(date) ?? 0) + 1);
        }
        for (const p of mine.forecast) {
            if (p.day || Number(p.start.slice(11, 13)) < 12) continue;
            const date = p.start.slice(0, 10);
            dayOf(t.id, date).night = p.f;
            nights.set(date, (nights.get(date) ?? 0) + 1);
        }
    }
    const most = (m: Map<string, number>) =>
        [...m]
            .filter(([, n]) => n > have / 2)
            .map(([d]) => d)
            .sort();
    if (have < towns.length / 2 || !days.size) return null;

    return { from: answer.from, days: most(days), nights: most(nights), at: (id, date) => by.get(`${id} ${date}`) };
}
const utc = (iso: string) => new Date(`${iso}T12:00:00Z`);
export const weekdayOf = (iso: string) => WEEKDAYS[utc(iso).getUTCDay()];
export const longDay = (iso: string) => `${MONTHS[utc(iso).getUTCMonth()]} ${utc(iso).getUTCDate()}, ${utc(iso).getUTCFullYear()}`;
export const shortDay = (iso: string) => `${MONTHS[utc(iso).getUTCMonth()].slice(0, 3)} ${utc(iso).getUTCDate()}`;
export const monthNumber = (iso: string) => Number(iso.slice(5, 7)) - 1;

// ---- colors ---------------------------------------------------------------------------------------------------------------------
const rgb = (hex: string) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
export function ramp(stops: Array<[number, string]>) {
    return (v: number): string => {
        const i = stops.findIndex(([x]) => v < x);
        if (i === 0) return stops[0][1];
        if (i < 0) return stops[stops.length - 1][1];
        const [[a, from], [b, to]] = [stops[i - 1], stops[i]];
        const [x, y] = [rgb(from), rgb(to)];

        return `#${x
            .map((c, k) =>
                Math.round(c + ((y[k] - c) * (v - a)) / (b - a))
                    .toString(16)
                    .padStart(2, '0'),
            )
            .join('')}`;
    };
}
/** Dark or white words, whichever reads better on a color. */
export function inkOn(hex: string): string {
    const [r, g, b] = rgb(hex).map((c) => (c / 255 <= 0.03928 ? c / 255 / 12.92 : ((c / 255 + 0.055) / 1.055) ** 2.4));

    return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.3 ? '#2E2A26' : '#FFFFFF';
}
export const HEAT = ramp([
    [15, '#1F4E86'],
    [32, '#5B90C6'],
    [48, '#B4CEE4'],
    [62, '#EFE6D2'],
    [78, '#EDBE93'],
    [94, '#CF6F40'],
    [108, '#8E2F14'],
]);
export const wet = (top: number) =>
    ramp([
        [0, '#F0E9DA'],
        [top * 0.3, '#A9C8E2'],
        [top * 0.65, '#3F7DBA'],
        [top, '#153F75'],
    ]);
const wind = (top: number) =>
    ramp([
        [0, '#EDEBDD'],
        [top * 0.35, '#8FC7BE'],
        [top * 0.7, '#2F9488'],
        [top, '#0B4F48'],
    ]);
/** Degrees below and above the usual. */
export const OFF = ramp([
    [-8, '#2A6FB0'],
    [0, '#F4EBD9'],
    [8, '#C1592F'],
    [15, '#8E2F14'],
]);

// ---- what the map and the height chart show -----------------------------------------------------------------------------------------
export type Mode = 'week' | 'year';
export type MeasureKey = 'hi' | 'lo' | 'rain' | 'gust';
export interface Measure {
    name: string;
    show: (v: number) => string;
    color: (v: number) => string;
    /** The colors' two ends, and their words. */
    ends: [number, number];
    words: [string, string];
    /** The scale of the height chart starts at zero. */
    zero?: boolean;
    top?: number;
    unit?: string;
    note?: string;
}
export const inch = (v: number) => (v < 0.05 ? '0' : v.toFixed(1));
const whole = (v: number) => String(Math.round(v));
const HOT_COLD = { show: deg, color: HEAT, ends: [15, 108] as [number, number], words: ['15°', '108°'] as [string, string] };
const SAME = 'The colors mean the same on each day and in each month.';
export const MEASURES: Record<Mode, Record<MeasureKey, Measure>> = {
    week: {
        hi: { name: 'Highs', ...HOT_COLD, note: SAME },
        lo: { name: 'Lows', ...HOT_COLD, note: SAME },
        rain: { name: 'Chance of rain', show: (v) => `${v}%`, color: wet(100), ends: [0, 100], words: ['0%', '100%'], zero: true, top: 100 },
        gust: { name: 'Wind', show: whole, color: wind(65), ends: [0, 65], words: ['0', '65 mph or more'], zero: true, unit: 'mph' },
    },
    year: {
        hi: { name: 'Highs', ...HOT_COLD, note: SAME },
        lo: { name: 'Lows', ...HOT_COLD, note: SAME },
        rain: { name: 'Rain', show: inch, color: wet(5), ends: [0, 5], words: ['0', '5 inches or more'], zero: true, unit: 'inches' },
        gust: {
            name: 'Windy days',
            show: whole,
            color: wind(24),
            ends: [0, 24],
            words: ['0', '24 days or more'],
            zero: true,
            unit: 'days',
            note: 'Days with a gust of 30 mph or more.',
        },
    },
};
export const rampColors = (m: Measure) => Array.from({ length: 9 }, (_, k) => m.color(m.ends[0] + ((m.ends[1] - m.ends[0]) * k) / 8));

/** A choice on the page: a day of this week, or a month of a usual year. */
export interface Choice {
    mode: Mode;
    m: MeasureKey;
    date: string;
    month: number;
}
export const datesFor = (week: Week, m: MeasureKey) => (m === 'lo' ? week.nights : week.days);
export function valueOf(t: ValleyTown, c: Choice, week: Week | null): number | null {
    if (c.mode === 'year') return t[c.m][c.month];
    const d = week?.at(t.id, c.date);

    return d ? (c.m === 'lo' ? d.night : d[c.m]) : null;
}

export interface Point {
    t: ValleyTown;
    v: number;
}
export const least = (a: Point[]) => a.reduce((b, x) => (x.v < b.v ? x : b));
export const most = (a: Point[]) => a.reduce((b, x) => (x.v > b.v ? x : b));
const avg = (a: number[]) => a.reduce((s, v) => s + v, 0) / a.length;
/** The straight line of a value against height: `k` for each 1,000 feet, and how close the towns lie to it. */
export function slope(points: Point[]) {
    const xs = points.map((p) => p.t.ft / 1000);
    const ys = points.map((p) => p.v);
    const [mx, my] = [avg(xs), avg(ys)];
    const sum = (f: (i: number) => number) => xs.reduce((s, _, i) => s + f(i), 0);
    const [xy, xx, yy] = [sum((i) => (xs[i] - mx) * (ys[i] - my)), sum((i) => (xs[i] - mx) ** 2), sum((i) => (ys[i] - my) ** 2)];
    const k = xx ? xy / xx : 0;

    return { k, r: xx && yy ? xy / Math.sqrt(xx * yy) : 0, at: (ft: number) => my + k * (ft / 1000 - mx) };
}
export const groupAverage = (points: Point[], g: Group) => {
    const a = points.filter((p) => p.t.group === g).map((p) => p.v);

    return a.length ? avg(a) : NaN;
};

// ---- which towns would suit you -------------------------------------------------------------------------------------------------------
export type FitKey = 'hot' | 'cold' | 'inches' | 'windy';
export interface Fit {
    k: FitKey;
    name: string;
    top: number;
    step: number;
    color: string;
    unit: [string, string];
}
export const FITS: Fit[] = [
    { k: 'hot', name: 'Days a year at 100° or hotter', top: 100, step: 5, color: '#C1592F', unit: ['day', 'days'] },
    { k: 'cold', name: 'Nights a year at freezing or below', top: 160, step: 5, color: '#2A6FB0', unit: ['night', 'nights'] },
    { k: 'inches', name: 'Inches of rain and melted snow a year', top: 25, step: 1, color: '#3F7DBA', unit: ['inch', 'inches'] },
    { k: 'windy', name: 'Days a year with gusts of 40 mph or more', top: 80, step: 5, color: '#2F9488', unit: ['day', 'days'] },
];
export type Limits = Record<FitKey, [number, number]>;
/** The lines reach as far as the towns do, should a new year carry one past the end. */
export const fitTop = (f: Fit, towns: ValleyTown[]) => Math.max(f.top, Math.ceil(Math.max(...towns.map((t) => t[f.k])) / f.step) * f.step);
export const wideOpen = (towns: ValleyTown[]) => Object.fromEntries(FITS.map((f) => [f.k, [0, fitTop(f, towns)]])) as Limits;
export const STARTS: Array<[string, Partial<Limits>]> = [
    ['Any weather', {}],
    ['Cool summers', { hot: [0, 10] }],
    ['Few freezing nights', { cold: [0, 20] }],
    ['Little wind', { windy: [0, 20] }],
    ['Dry', { inches: [0, 8] }],
];
export const fits = (t: ValleyTown, limits: Limits) => FITS.every((f) => t[f.k] >= limits[f.k][0] && t[f.k] <= limits[f.k][1]);
/** Dots piled up from a line so that none covers another. */
export function pile(xs: number[], size: number): number[] {
    const put: Array<{ x: number; row: number }> = [];
    const order = xs.map((x, i) => ({ x, i })).sort((a, b) => a.x - b.x);
    const rows = Array<number>(xs.length).fill(0);
    for (const { x, i } of order) {
        let row = 0;
        while (put.some((p) => p.row === row && Math.abs(p.x - x) < size)) row++;
        put.push({ x, row });
        rows[i] = row;
    }

    return rows;
}

// ---- the map ----------------------------------------------------------------------------------------------------------------------------
export interface Mark {
    x: number;
    y: number;
    /** Where the town is; its mark is moved off it where towns crowd. */
    x0: number;
    y0: number;
}
type Box = [number, number, number, number];
export interface Label {
    x: number;
    y: number;
    anchor: 'start' | 'middle' | 'end';
}
const LATS = [33.93, 35.2];
/** The shaded ground: what scripts/weather/relief/make_relief.py (in the project's root) drew, with even steps of longitude and latitude. The number after `?v=` goes up when it is drawn again, so that no browser keeps the old one. */
export const RELIEF = { src: '/images/valley-relief.webp?v=2', west: -118.5, east: -116 };
const LAND: Array<[string, number, number]> = [
    ['Mojave Desert', 35.12, -117.33],
    ['San Gabriel Mountains', 34.24, -117.98],
    ['San Bernardino Mountains', 34.06, -116.72],
];
/** The order in which names get a place, the ones that help most in finding your way first. The rest follow by height. */
const FIRST = [
    'Victorville',
    'Barstow',
    'Lancaster',
    'Palmdale',
    'Big Bear City',
    'Joshua Tree',
    'Redlands',
    'Wrightwood',
    'Mojave',
    'California City',
    'Newberry Springs',
    'Fontana',
    'Lucerne Valley',
    'Helendale',
    'Yermo',
    'Phelan',
    'Morongo Valley',
    'Yucca Valley',
    'Hesperia',
    'Yucaipa',
];
const meets = (a: Box, b: Box) => a[0] < b[2] && a[2] > b[0] && a[1] < b[3] && a[3] > b[1];

export function layMap(towns: ValleyTown[], width: number) {
    const big = width > 440;
    const [w, h] = big ? [38, 24] : [13, 13]; // on a phone a town is a dot, and the names carry the values
    const gap = big ? 3 : 0.5;
    const size = big ? 12 : 11;
    const pad = big ? 44 : 18;
    const west = Math.min(...towns.map((t) => t.lon));
    const east = Math.max(...towns.map((t) => t.lon));
    const across = Math.cos((34.55 * Math.PI) / 180);
    const scale = (width - 2 * pad) / ((east - west) * across);
    const height = Math.round((LATS[1] - LATS[0]) * scale);
    const px = (lon: number) => pad + (lon - west) * across * scale;
    const py = (lat: number) => (LATS[1] - lat) * scale;

    const marks: Mark[] = towns.map((t) => ({ x: px(t.lon), y: py(t.lat), x0: px(t.lon), y0: py(t.lat) }));
    for (let n = 0; n < 400; n++) {
        for (const p of marks) {
            p.x += (p.x0 - p.x) * 0.04;
            p.y += (p.y0 - p.y) * 0.04;
        }
        for (let i = 0; i < marks.length; i++)
            for (let j = i + 1; j < marks.length; j++) {
                const [a, b] = [marks[i], marks[j]];
                const [dx, dy] = [b.x - a.x || 0.1, b.y - a.y || 0.1];
                const [ox, oy] = [w + gap - Math.abs(dx), h + gap - Math.abs(dy)];
                if (ox <= 0 || oy <= 0) continue;
                const sideways = ox / w < oy / h;
                const by = ((sideways ? ox : oy) / 2) * Math.sign(sideways ? dx : dy);
                if (sideways) [a.x, b.x] = [a.x - by, b.x + by];
                else [a.y, b.y] = [a.y - by, b.y + by];
            }
        for (const p of marks) {
            p.x = Math.min(width - w / 2 - 3, Math.max(w / 2 + 3, p.x));
            p.y = Math.min(height - h / 2 - 3, Math.max(h / 2 + 3, p.y));
        }
    }

    const mile = scale / 69;
    const bar = 20 * mile;
    const taken: Box[] = marks.map((p) => [p.x - w / 2, p.y - h / 2, p.x + w / 2, p.y + h / 2]);
    taken.push([0, height - 34, bar + 24, height]);
    const free = (r: Box) => r[0] > 2 && r[2] < width - 2 && r[1] > 2 && r[3] < height - 2 && !taken.some((q) => meets(r, q));
    const land = !big
        ? []
        : LAND.flatMap(([name, lat, lon]) => {
              const long = name.length * 7;
              const x = Math.min(width - long - 6, Math.max(6, px(lon) - long / 2));
              const y = py(lat);
              const box: Box = [x, y - 14, x + long, y + 4];
              if (!free(box)) return [];
              taken.push(box);
              return [{ name, x, y }];
          });

    const labels = new Map<string, Label>();
    const order = [...FIRST, ...towns.map((t) => t.name).filter((n) => !FIRST.includes(n))];
    for (const name of order) {
        const p = marks[towns.findIndex((t) => t.name === name)];
        if (!p) continue;
        const long = (name.length + (big ? 0 : 5)) * size * 0.55 + 4;
        const [below, above] = [p.y + h / 2 + size, p.y - h / 2 - 4];
        const places: Label[] = [
            { x: p.x, y: below, anchor: 'middle' },
            { x: p.x, y: above, anchor: 'middle' },
            { x: p.x + w / 2 + 4, y: p.y + 4, anchor: 'start' },
            { x: p.x - w / 2 - 4, y: p.y + 4, anchor: 'end' },
            { x: p.x + w / 2 - 4, y: below, anchor: 'end' },
            { x: p.x - w / 2 + 4, y: below, anchor: 'start' },
            { x: p.x + w / 2 - 4, y: above, anchor: 'end' },
            { x: p.x - w / 2 + 4, y: above, anchor: 'start' },
        ];
        const place = places.find((l) => {
            const left = l.anchor === 'middle' ? l.x - long / 2 : l.anchor === 'start' ? l.x : l.x - long;
            const box: Box = [left, l.y - size + 1, left + long, l.y + 3];
            if (!free(box)) return false;
            taken.push(box);
            return true;
        });
        if (place) labels.set(name, place);
    }

    const relief = { x: px(RELIEF.west), y: 0, width: px(RELIEF.east) - px(RELIEF.west), height };

    return { big, w, h, size, width, height, marks, labels, land, bar, relief };
}

/** Places for a few names on the height chart: the two ends first, then towns people know. */
export function nameDots(dots: Array<{ name: string; x: number; y: number }>, first: string[], box: Box) {
    const taken: Box[] = dots.map((d) => [d.x - 7, d.y - 7, d.x + 7, d.y + 7]);
    const known = ['Big Bear City', 'Wrightwood', 'Redlands', 'Victorville', 'Yermo', 'Phelan', 'Crestline', 'Joshua Tree'];

    return [...new Set([...first, ...known])].flatMap((name) => {
        const d = dots.find((q) => q.name === name);
        if (!d) return [];
        const long = name.length * 6.6 + 2;
        const places: Label[] = [
            { x: d.x, y: d.y - 11, anchor: 'middle' },
            { x: d.x, y: d.y + 20, anchor: 'middle' },
            { x: d.x + 11, y: d.y + 4, anchor: 'start' },
            { x: d.x - 11, y: d.y + 4, anchor: 'end' },
        ];
        const place = places.find((l) => {
            const left = l.anchor === 'middle' ? l.x - long / 2 : l.anchor === 'start' ? l.x : l.x - long;
            const r: Box = [left, l.y - 11, left + long, l.y + 3];
            if (r[0] < box[0] || r[1] < box[1] || r[2] > box[2] || r[3] > box[3] || taken.some((q) => meets(r, q))) return false;
            taken.push(r);
            return true;
        });

        return place ? [{ name, ...place }] : [];
    });
}
