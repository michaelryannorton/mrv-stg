/**
 * Compare Cities: two to four communities side by side, for the same measures and the same dates. Not on the old production
 * site. The figures come from the functions City Explorer and the Overview use (stats.ts, overview.ts), so a number here is
 * the number there. Only the chosen communities are requested, one request each, from 2017 on: the record before 2017 comes
 * from a coarser model (docs/data-sources/open-meteo.md).
 */
import type { ChartConfiguration } from 'chart.js';
import { fetchJson, MRV_API_BASE, type FetchLike } from './api';
import { CATEGORICAL } from './chart-theme';
import { METRICS } from './overview';
import { computeAnnualSummary, computeMonthlyNormals, dateParts, mean, MONTH_NAMES, num, skyOfDay, type ApiRow, type DayRow } from './stats';
import { CORRECTED } from './weather-data';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Cfg = ChartConfiguration<any, any, any>;

export const MIN_CITIES = 2;
export const MAX_CITIES = 4;
export const FIRST_DAY = '2017-01-01';
/** A valley community and a mountain one: what the page shows before anything is chosen. */
export const DEFAULT_CITIES = ['Victorville', 'Big Bear City'];

/** The first four series colors tell each other apart in every pair, also with color blindness (dataviz validator, 2026-12-27). */
export const SLOT_COLORS = CATEGORICAL.slice(0, MAX_CITIES);
const SLOT_POINTS = ['circle', 'rect', 'triangle', 'rectRot'];

export type Measure = 'high' | 'low';
export type Range = '30' | '90' | '365';
export const MEASURES: Array<{ key: Measure; label: string }> = [
    { key: 'high', label: 'Highs' },
    { key: 'low', label: 'Lows' },
];
export const RANGES: Array<{ key: Range; label: string }> = [
    { key: '30', label: 'Last 30 Days' },
    { key: '90', label: 'Last 90 Days' },
    { key: '365', label: 'Last 12 Months' },
];

/**
 * The chosen communities by place. A community keeps its place, and with it its color, while others are added or removed;
 * an empty place is null.
 */
export type Slots = Array<string | null>;
export interface CompareState {
    slots: Slots;
    measure: Measure;
    range: Range;
}

export const chosen = (slots: Slots): string[] => slots.filter((s): s is string => s !== null);

/** The page's choices from its address. Unknown, repeated and surplus names are dropped; fewer than two are filled up. */
export function stateFromSearch(search: string, names: string[]): CompareState {
    const params = new URLSearchParams(search);
    const wanted = (params.get('cities') ?? '').split(',').map((s) => s.trim().toLowerCase());
    const found: string[] = [];
    for (const w of wanted) {
        const name = names.find((n) => n.toLowerCase() === w);
        if (name && !found.includes(name) && found.length < MAX_CITIES) found.push(name);
    }
    for (const name of [...DEFAULT_CITIES, ...names]) {
        if (found.length >= MIN_CITIES) break;
        if (names.includes(name) && !found.includes(name)) found.push(name);
    }

    return {
        slots: Array.from({ length: MAX_CITIES }, (_, i) => found[i] ?? null),
        measure: params.get('measure') === 'low' ? 'low' : 'high',
        range: RANGES.find((r) => r.key === params.get('range'))?.key ?? '90',
    };
}

export function searchOf(state: CompareState): string {
    const params = new URLSearchParams({ cities: chosen(state.slots).join(',') });
    if (state.measure !== 'high') params.set('measure', state.measure);
    if (state.range !== '90') params.set('range', state.range);

    return params.toString();
}

/** Puts a community in a place. A community already chosen elsewhere is refused. */
export const setSlot = (slots: Slots, index: number, name: string): Slots =>
    slots.includes(name) ? slots : slots.map((s, i) => (i === index ? name : s));

/** Adds a community in the first empty place; nothing changes when all are taken. */
export const addCity = (slots: Slots, name: string): Slots => setSlot(slots, slots.indexOf(null), name);

/** Empties a place, as long as two communities remain to compare. */
export const removeSlot = (slots: Slots, index: number): Slots =>
    chosen(slots).length > MIN_CITIES ? slots.map((s, i) => (i === index ? null : s)) : slots;

// ---- Data --------------------------------------------------------------------------------------------------------------

const COLUMNS = ['temp_max_f', 'temp_min_f', 'precipitation_in', 'wind_gust_max_mph', 'weather_condition', 'cloud_cover_avg_pct'];

export function createCompareData(fetchImpl?: FetchLike, apiBase = MRV_API_BASE) {
    let list: Promise<Map<string, number | string>> | null = null;
    const days = new Map<string, Promise<DayRow[]>>();

    /** The named communities and their ids, in alphabetical order. */
    function cities(): Promise<Map<string, number | string>> {
        list ??= fetchJson<Array<Record<string, unknown>>>(`${apiBase}/query.php?table=cities&limit=2000`, fetchImpl).then(
            (rows) =>
                new Map(
                    rows
                        .filter((r) => r.place_type === 'city')
                        .map((r) => [r.name as string, r.id as number | string] as const)
                        .sort((a, b) => a[0].localeCompare(b[0])),
                ),
        );
        // A failed request is not remembered, so choosing again asks again.
        list.catch(() => (list = null));

        return list;
    }

    /** One community's daily rows from 2017 on. */
    function rows(name: string): Promise<DayRow[]> {
        const known = days.get(name);
        if (known) return known;
        const request = (async () => {
            const id = (await cities()).get(name);
            if (id === undefined) throw new Error(`Unknown community "${name}"`);
            const raw = await fetchJson<ApiRow[]>(
                `${apiBase}/query.php?table=weather_daily&columns=${COLUMNS.join(',')}&city_id=${id}&from=${FIRST_DAY}&limit=20000&${CORRECTED}`,
                fetchImpl,
            );
            if (!raw.length) throw new Error(`No rows for "${name}"`);

            return raw.map((r) => ({
                date: r.date,
                tmax: num(r.temp_max_f),
                tmin: num(r.temp_min_f),
                fmax: null,
                fmin: null,
                precip: num(r.precipitation_in),
                gust: num(r.wind_gust_max_mph),
                wx: skyOfDay(r),
            }));
        })();
        days.set(name, request);
        request.catch(() => days.delete(name));

        return request;
    }

    return { cities, rows };
}

export const compareData = createCompareData();

// ---- What is shown -----------------------------------------------------------------------------------------------------

/** One community as the page draws it: its place decides its color and marker. */
export interface Series {
    name: string;
    slot: number;
    rows: DayRow[];
}

export function seriesOf(slots: Slots, loaded: Record<string, DayRow[] | undefined>): Series[] {
    return slots.flatMap((name, slot) => (name && loaded[name] ? [{ name, slot, rows: loaded[name] as DayRow[] }] : []));
}

/** Days a year that pass a test, averaged over the years with at least 360 days of data (a year under way would count low). */
export function daysPerYear(rows: DayRow[], test: (r: DayRow) => boolean): number | null {
    const years = new Map<number, { days: number; hits: number }>();
    for (const r of rows) {
        const { year } = dateParts(r.date);
        const y = years.get(year) ?? { days: 0, hits: 0 };
        y.days += 1;
        if (test(r)) y.hits += 1;
        years.set(year, y);
    }

    return mean(
        [...years.values()].filter((y) => y.days >= 360).map((y) => y.hits),
        0,
    );
}

/** "2024-07-07" as "Jul 7, 2024". */
export function dayLabel(date: string): string {
    const { year, month, day } = dateParts(date);

    return `${MONTH_NAMES[month - 1]} ${day}, ${year}`;
}

export interface GlanceRow {
    label: string;
    /** One value for each series, in order; `sub` is the date of a record. */
    cells: Array<{ value: string; sub?: string }>;
}

function figures(rows: DayRow[]) {
    const normals = computeMonthlyNormals(rows);
    const summary = computeAnnualSummary(rows);

    return {
        summerHigh: METRICS.summerHigh.compute(normals, summary),
        winterLow: METRICS.winterLow.compute(normals, summary),
        annualPrecip: METRICS.annualPrecip.compute(normals, summary),
        hotDays: daysPerYear(rows, (r) => r.tmax != null && r.tmax >= 100),
        freezingNights: daysPerYear(rows, (r) => r.tmin != null && r.tmin <= 32),
        clearDays: daysPerYear(
            rows.filter((r) => r.wx !== null),
            (r) => r.wx === 'Clear sky' || r.wx === 'Mainly clear',
        ),
        wetDays: daysPerYear(rows, (r) => r.precip != null && r.precip >= 0.1),
        records: summary.records,
    };
}

export function glanceRows(series: Series[]): GlanceRow[] {
    const all = series.map((s) => figures(s.rows));
    const plain = (label: string, pick: (f: (typeof all)[number]) => number | null, unit: string): GlanceRow => ({
        label,
        cells: all.map((f) => ({ value: pick(f) === null ? '—' : `${pick(f)}${unit}` })),
    });
    const record = (label: string, pick: (f: (typeof all)[number]) => DayRow | null, field: 'tmax' | 'tmin' | 'gust', unit: string): GlanceRow => ({
        label,
        cells: all.map((f) => {
            const day = pick(f);

            return day ? { value: `${day[field]}${unit}`, sub: dayLabel(day.date) } : { value: '—' };
        }),
    });

    return [
        plain('Average summer high', (f) => f.summerHigh, '°F'),
        plain('Average winter low', (f) => f.winterLow, '°F'),
        plain('Days at 100°F or hotter, a year', (f) => f.hotDays, ''),
        plain('Nights at 32°F or colder, a year', (f) => f.freezingNights, ''),
        plain('Clear or mostly clear days, a year', (f) => f.clearDays, ''),
        plain('Rain and melted snow, a year', (f) => f.annualPrecip, ' in'),
        plain('Wet days (0.1 inch or more), a year', (f) => f.wetDays, ''),
        record('Hottest day', (f) => f.records.hottest, 'tmax', '°F'),
        record('Coldest night', (f) => f.records.coldest, 'tmin', '°F'),
        record('Strongest gust', (f) => f.records.windiest, 'gust', ' mph'),
    ];
}

/** The main differences in words, or an empty text while fewer than two communities are loaded. */
export function summaryText(series: Series[]): string {
    if (series.length < 2) return '';
    const all = series.map((s) => ({ name: s.name, ...figures(s.rows) }));
    const ends = (key: 'summerHigh' | 'annualPrecip') => {
        const known = all.filter((f) => f[key] !== null).sort((a, b) => (b[key] as number) - (a[key] as number));

        return known.length > 1 && known[0][key] !== known[known.length - 1][key] ? { most: known[0], least: known[known.length - 1] } : null;
    };
    const heat = ends('summerHigh');
    const rain = ends('annualPrecip');
    const text = [];
    if (heat) {
        const gap = mean([(heat.most.summerHigh as number) - (heat.least.summerHigh as number)]);
        text.push(`Summer days in ${heat.most.name} are ${gap}°F hotter on average than in ${heat.least.name}.`);
    }
    if (rain) {
        text.push(
            `In a year ${rain.most.name} gets ${rain.most.annualPrecip} inches of rain and melted snow, and ${rain.least.name} gets ${rain.least.annualPrecip}.`,
        );
    }

    return text.join(' ');
}

const line = (s: Series, data: Array<number | null>, points: boolean) => ({
    label: s.name,
    data,
    borderColor: SLOT_COLORS[s.slot],
    backgroundColor: SLOT_COLORS[s.slot],
    borderWidth: 2,
    tension: points ? 0.3 : 0.2,
    pointStyle: SLOT_POINTS[s.slot],
    pointRadius: points ? 4 : 0,
    pointHoverRadius: 5,
});

/** The tooltip lists every community for the month or day under the pointer. */
const options = (unit: string, axis: string, zero: boolean) => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    scales: { y: { title: { display: true, text: axis }, beginAtZero: zero }, x: { grid: { display: false }, ticks: { maxTicksLimit: 12 } } },
    plugins: {
        legend: { position: 'top', labels: { boxHeight: 7 } },
        tooltip: {
            callbacks: {
                label: (ctx: { dataset: { label: string }; parsed: { y: number | null } }) => `${ctx.dataset.label}: ${ctx.parsed.y ?? '—'}${unit}`,
            },
        },
    },
});

export function monthlyTemperatureChart(series: Series[], measure: Measure): Cfg {
    return {
        type: 'line',
        data: {
            labels: MONTH_NAMES,
            datasets: series.map((s) =>
                line(
                    s,
                    computeMonthlyNormals(s.rows).map((n) => (measure === 'high' ? n.avgTmax : n.avgTmin)),
                    true,
                ),
            ),
        },
        options: options('°F', '°F', false),
    };
}

export function monthlyPrecipitationChart(series: Series[]): Cfg {
    return {
        type: 'bar',
        data: {
            labels: MONTH_NAMES,
            datasets: series.map((s) => ({
                label: s.name,
                data: computeMonthlyNormals(s.rows).map((n) => n.avgPrecip),
                backgroundColor: SLOT_COLORS[s.slot],
                pointStyle: SLOT_POINTS[s.slot],
                borderRadius: 4,
            })),
        },
        options: options(' in', 'inches', true),
    };
}

/** The same days for each community, ending on the newest day any of them has. A day without data is a gap in its line. */
export function dailyChart(series: Series[], measure: Measure, range: Range): { config: Cfg; first: string; last: string } | null {
    const last = series.reduce((newest, s) => (s.rows[s.rows.length - 1].date > newest ? s.rows[s.rows.length - 1].date : newest), '');
    if (!last) return null;
    const { year, month, day } = dateParts(last);
    const dates = Array.from({ length: Number(range) }, (_, i) =>
        new Date(Date.UTC(year, month - 1, day - Number(range) + 1 + i)).toISOString().slice(0, 10),
    );
    const field = measure === 'high' ? 'tmax' : 'tmin';

    return {
        first: dates[0],
        last,
        config: {
            type: 'line',
            data: {
                labels: dates.map(dayLabel),
                datasets: series.map((s) => {
                    const byDate = new Map(s.rows.slice(-400).map((r) => [r.date, r[field]]));

                    return line(
                        s,
                        dates.map((d) => byDate.get(d) ?? null),
                        false,
                    );
                }),
            },
            options: options('°F', '°F', false),
        },
    };
}
