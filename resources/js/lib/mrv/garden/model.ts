/**
 * The figures behind Garden & Grow: one town as the server sums it up (App\Support\Weather\GardenSummary), and the rules that turn
 * frost, topsoil warmth, water use and winter cold into an answer for a date. A date is a slot, 0 to 365, as in ../town/days.ts.
 */
import { fetchJson, MRV_API_BASE, type FetchLike } from '../api';
import { mean, MLEN, monthOf, MSTART, slotOf, sum } from '../town/days';
import type { TownNow } from '../town/now';

export interface Ground {
    /** The share of the land by the kind of soil in its top foot. */
    kinds: Record<string, number>;
    ph: number;
    /** Inches of water that a foot of soil holds for plants. */
    holds: number;
    /** Organic matter, percent. */
    om: number;
    /** The share of the land with a layer within 40 inches that stops roots, salty, and high in sodium. */
    stop: number;
    salt: number;
    sodium: number;
}
export type GroundMarks = Pick<Ground, 'ph' | 'holds' | 'om' | 'stop'>;
export interface GardenAnswer {
    /** "2017 to 2025": the years behind every figure. */
    span: string;
    last: string;
    /** The nights with frost risk in each year: the slot, and 1 for a hard freeze. */
    years: Array<{ y: number; nights: Array<[number, number]> }>;
    /** Hours below 45° in each winter. */
    winters: number[];
    /** By slot: the usual high, topsoil warmth, inches a day lost by watered grass, and inches of rain a day. */
    heat: number[];
    soil: number[];
    use: number[];
    rain: number[];
    ground: Ground & { name: string };
    grounds: GroundMarks[];
}
const kept = new Map<number, Promise<GardenAnswer>>();
/** Kept for the visit. A failure is forgotten. */
export function fetchGarden(id: number, fetchImpl?: FetchLike): Promise<GardenAnswer> {
    let answer = kept.get(id);
    if (!answer) {
        answer = fetchJson<GardenAnswer>(`${MRV_API_BASE}/garden/${id}`, fetchImpl);
        answer.catch(() => kept.delete(id));
        kept.set(id, answer);
    }

    return answer;
}

export interface GardenYear {
    y: number;
    nights: Array<[number, number]>;
    /** The last night with frost risk before July, -1 when there was none; and the first after it, 366 when there was none. */
    spring: number;
    fall: number;
}
export interface Garden extends Omit<GardenAnswer, 'years'> {
    name: string;
    years: GardenYear[];
    spring: number[];
    fall: number[];
    /** By slot: the years with a hard freeze within the next 30 days. */
    hardAhead: number[];
    /** Frost risk was over by this date in all years but one. */
    safe: number;
    /** The middle and the earliest first night of fall with frost risk. */
    usualFall: number;
    early: number;
}
/** The year is split here, at July 1. */
export const MID = MSTART[6];
const DAYS = Array.from({ length: 366 }, (_, d) => d);

export function makeGarden(name: string, answer: GardenAnswer): Garden {
    const years = answer.years.map(({ y, nights }) => {
        const slots = nights.map(([s]) => s);

        return { y, nights, spring: Math.max(-1, ...slots.filter((s) => s < MID)), fall: Math.min(366, ...slots.filter((s) => s >= MID)) };
    });
    const sorted = (a: number[]) => [...a].sort((x, y) => x - y);
    const spring = sorted(years.map((q) => q.spring));
    const fall = sorted(years.map((q) => q.fall));

    return {
        ...answer,
        name,
        years,
        spring,
        fall,
        hardAhead: DAYS.map((s) => years.filter((q) => q.nights.some(([c, hard]) => hard && (c - s + 366) % 366 <= 30)).length),
        safe: spring[Math.max(0, spring.length - 2)],
        usualFall: fall[Math.floor((fall.length - 1) / 2)],
        early: fall[0],
    };
}
/** Years in which frost risk came again after a date in spring, or had begun by a date in fall. */
export const ahead = (g: Garden, d: number) => g.years.filter((q) => (d < MID ? q.spring > d : q.fall <= d)).length;
export const latestSpring = (g: Garden) => g.spring[g.spring.length - 1];

// ---- the week -------------------------------------------------------------------------------------------------------------------------
export interface Night {
    /** The date on which the night begins. */
    date: string;
    lo: number;
}
/** The nights of the forecast that have not begun by noon of their day. */
export const forecastNights = (periods: TownNow['forecast']): Night[] =>
    (periods ?? []).filter((p) => !p.day && Number(p.start.slice(11, 13)) >= 12).map((p) => ({ date: p.start.slice(0, 10), lo: p.f }));

// ---- what to sow ------------------------------------------------------------------------------------------------------------------------
export interface Crop {
    name: string;
    /** Days from seed to harvest for a crop that frost kills; 0 for one that takes a light frost. */
    need: number;
    /** Topsoil warmth: the least the seed comes up in, its best from and to, and the most. */
    least: number;
    from: number;
    to: number;
    most: number;
    /** Days to come up at 32, 41, 50, 59, 68, 77, 86 and 95 degrees; null where the seed does not, or is not known to. */
    up: Array<number | null> | null;
}
const crop = (name: string, need: number, least: number, from: number, to: number, most: number, up: Crop['up'] = null): Crop => ({
    name,
    need,
    least,
    from,
    to,
    most,
    up,
});
const _ = null;
/**
 * Soil warmth and days to come up: UC Master Gardener Program, after J. F. Harrington. Days to harvest: UC Marin Master Gardeners,
 * and 60 where that guide gives none.
 */
export const CROPS: Crop[] = [
    crop('Lettuce', 0, 32, 60, 75, 85, [49, 14.9, 7, 3.9, 2.6, 2.2, 2.6, _]),
    crop('Spinach', 0, 32, 65, 75, 75, [62.6, 22.5, 11.7, 6.9, 5.7, 5.1, 6.4, _]),
    crop('Peas', 0, 40, 65, 75, 85, [_, 36, 13.5, 9.4, 7.5, 6.2, 5.9, _]),
    crop('Radishes', 0, 40, 65, 85, 95, [_, 29, 11.2, 6.3, 4.2, 3.5, 3, _]),
    crop('Carrots', 0, 40, 65, 85, 95, [_, 50.6, 17.3, 10.1, 6.9, 6.2, 6, 8.6]),
    crop('Beets', 0, 40, 65, 85, 95, [_, 42, 16.7, 9.7, 6.2, 5, 4.5, 4.6]),
    crop('Cabbage', 0, 40, 60, 85, 95, [_, _, 14.6, 8.7, 5.8, 4.5, 3.5, _]),
    crop('Onions', 0, 32, 65, 85, 95, [135.8, 30.6, 13.4, 7.1, 4.6, 3.6, 3.9, 12.5]),
    crop('Tomatoes', 60, 50, 65, 85, 95, [_, _, 42.9, 13.6, 8.2, 5.9, 5.9, 9.2]),
    crop('Peppers', 60, 60, 65, 75, 95, [_, _, _, 25, 12.5, 8.4, 7.6, 8.8]),
    crop('Snap beans', 53, 60, 75, 85, 95, [_, _, _, 16.1, 11.4, 8.1, 6.4, 6.2]),
    crop('Sweet corn', 60, 50, 65, 95, 105, [_, _, 21.6, 12.4, 6.9, 4, 3.7, 3.4]),
    crop('Cucumbers', 60, 60, 65, 95, 105, [_, _, _, 13, 6.2, 4, 3.1, 3]),
    crop('Summer squash', 50, 60, 85, 95, 105),
    crop('Melons', 90, 60, 75, 85, 105, [_, _, _, _, 8.4, 4, 3.1, _]),
    crop('Pumpkins', 100, 60, 85, 95, 105),
];
/** The topsoil is at its best for the seed; the seed comes up, but not at its best; or the reason to wait. */
export type Sowing = 'best' | 'fair' | 'frost' | 'late' | 'cold' | 'hot';
export const canSow = (s: Sowing) => s === 'best' || s === 'fair';

export function sowing(g: Garden, c: Crop, d: number): Sowing {
    const warmth = g.soil[d];
    if (c.need) {
        if (d < MID && ahead(g, d) > 1) return 'frost';
        if (d >= MID && d + c.need > g.usualFall) return 'late';
    } else if (g.hardAhead[d] > g.years.length / 2) return 'frost';
    if (warmth < c.least) return 'cold';
    if (warmth > c.most) return 'hot';

    return warmth >= c.from && warmth <= c.to ? 'best' : 'fair';
}
/** Days to come up on a date, from the two nearest warmths in the table; null where the table has nothing near. */
export function daysUp(g: Garden, c: Crop, d: number): number | null {
    if (!c.up) return null;
    const x = (g.soil[d] - 32) / 9;
    const i = Math.floor(x);
    const [a, b] = [c.up[i] ?? null, c.up[i + 1] ?? null];
    if (a !== null && b !== null) return a + (b - a) * (x - i);
    if (a === null && b === null) return null;

    return Math.abs(x - i - (a === null ? 1 : 0)) < 0.5 ? (a ?? b) : null;
}
/** The year of a crop as runs of days that have the same answer, both ends included. */
export function sowingRuns(g: Garden, c: Crop): Array<{ from: number; to: number; is: Sowing }> {
    const out: Array<{ from: number; to: number; is: Sowing }> = [];
    for (const d of DAYS) {
        const is = sowing(g, c, d);
        const run = out[out.length - 1];
        if (run?.is === is) run.to = d;
        else out.push({ from: d, to: d, is });
    }

    return out;
}
/** The stretches in which a crop can be sown; one that runs over the new year is put back together, its start after its end. */
export function sowingSpans(g: Garden, c: Crop): Array<[number, number]> {
    const spans: Array<[number, number]> = [];
    for (const r of sowingRuns(g, c)) {
        if (!canSow(r.is)) continue;
        const before = spans[spans.length - 1];
        if (before && before[1] === r.from - 1) before[1] = r.to;
        else spans.push([r.from, r.to]);
    }
    if (spans.length > 1 && spans[0][0] === 0 && spans[spans.length - 1][1] === 365) {
        const start = (spans.pop() as [number, number])[0];
        spans.push([start, (spans.shift() as [number, number])[1]]);
    }

    return spans;
}
/** The next date on which anything can be sown, from a date on which nothing can. */
export const nextSowing = (g: Garden, d: number): number | null =>
    DAYS.map((k) => (d + k) % 366).find((s) => CROPS.some((c) => canSow(sowing(g, c, s)))) ?? null;
/** The first and last date on which the usual high is above 90°, where tomatoes stop setting fruit (UC Marin Master Gardeners). */
export function tomatoHeat(g: Garden): [number, number] | null {
    const hot = DAYS.filter((d) => g.heat[d] > 90);

    return hot.length ? [hot[0], hot[hot.length - 1]] : null;
}

// ---- how much water ---------------------------------------------------------------------------------------------------------------------
/** The share of the loss from watered grass that each kind of plant uses: UC Center for Landscape and Urban Horticulture. */
export const PLANTS = [
    { key: 'veg', label: 'Vegetables', words: 'vegetables', share: 1 },
    { key: 'cool', label: 'Fescue lawn', words: 'fescue lawn', share: 0.8 },
    { key: 'warm', label: 'Bermuda lawn', words: 'bermuda lawn', share: 0.6 },
    { key: 'fruit', label: 'Fruit trees', words: 'fruit trees', share: 0.8 },
    { key: 'desert', label: 'Desert plants', words: 'desert plants', share: 0.3 },
] as const;
export type Plant = (typeof PLANTS)[number];
/** Gallons in an inch of water over a square foot. */
const GALLONS = 0.623;
export interface Water {
    plant: Plant;
    area: number;
    /** By slot, gallons a week. */
    use: number[];
    rain: number[];
    /** Rain over the year as a share of what the plants use. */
    covers: number;
}
export function waterFor(g: Garden, plant: Plant, area: number): Water {
    const use = g.use.map((v) => v * 7 * plant.share * area * GALLONS);
    const rain = g.rain.map((v) => v * 7 * area * GALLONS);

    return { plant, area, use, rain, covers: sum(rain) / sum(use) };
}
export const byMonth = (values: number[]) => MLEN.map((n, m) => mean(values.slice(MSTART[m], MSTART[m] + n)));
/** Days until vegetables use half the water that a foot of the usual ground holds, by month. */
export const soaking = (g: Garden) => byMonth(g.use.map((v) => g.ground.holds / 2 / v));

const AREAS = [25, 50, 100, 200, 400, 600, 800, 1000, 1500, 2000, 3000, 5000, 10000];
export const MAX_AREA = 99999;
export const settleArea = (v: number) => Math.max(1, Math.min(MAX_AREA, Math.round(v)));
export const nextArea = (area: number, up: boolean): number =>
    (up ? AREAS.find((v) => v > area) : [...AREAS].reverse().find((v) => v < area)) ?? (up ? Math.max(area, AREAS[AREAS.length - 1]) : area);

// ---- fruit trees ------------------------------------------------------------------------------------------------------------------------
/** The hours below 45° that most kinds need, from the least to the most: UC Statewide IPM Program. */
export const FRUITS: Array<{ name: string; from: number; to: number }> = [
    { name: 'Apples', from: 1200, to: 1500 },
    { name: 'Cherries', from: 800, to: 1200 },
    { name: 'European plums', from: 700, to: 1000 },
    { name: 'Peaches, nectarines', from: 600, to: 900 },
    { name: 'Apricots', from: 600, to: 900 },
    { name: 'Pears', from: 600, to: 800 },
    { name: 'Japanese plums', from: 500, to: 900 },
];
/** Enough for each kind in every winter; for the least needy kinds in every winter; in some winters; or in none. */
export type Cold = 'all' | 'most' | 'some' | 'none';
export function coldFor(g: Pick<Garden, 'winters'>, f: { from: number; to: number }): { is: Cold; winters: number } {
    const n = g.winters.length;
    const some = g.winters.filter((h) => h >= f.from).length;
    const full = g.winters.filter((h) => h >= f.to).length;

    return { is: full === n ? 'all' : some === n ? 'most' : some ? 'some' : 'none', winters: some };
}

// ---- the address of the page ------------------------------------------------------------------------------------------------------------
/** `date=05-15`, or null for anything else. */
export function dateFrom(search: string): number | null {
    const [, m, d] = (new URLSearchParams(search).get('date') ?? '').match(/^(\d\d)-(\d\d)$/)?.map(Number) ?? [];

    return m >= 1 && m <= 12 && d >= 1 && d <= MLEN[m - 1] ? slotOf(m - 1, d) : null;
}
/** The town, and the date when it is not today. */
export function searchOf(town: string, date: number, today: number): string {
    const p = new URLSearchParams({ city: town });
    const m = monthOf(date);
    const two = (n: number) => String(n).padStart(2, '0');
    if (date !== today) p.set('date', `${two(m + 1)}-${two(date - MSTART[m] + 1)}`);

    return p.toString();
}
