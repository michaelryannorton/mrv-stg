/**
 * One community's days, and what is usual there: the figures behind every chart on Weather by Town (pages/city/index.tsx).
 *
 * A day has a place in the calendar, its `slot`, from 0 (January 1) to 365 (December 31); February 29 is slot 59 in every year, so
 * the same date has the same slot in each. Values are kept in arrays by day number from January 1, 2017, with NaN where there is
 * no value. 2017 is the first year because the values of 2016 come from another weather model.
 */
export const M = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
export const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
export const MLEN = [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
export const MSTART = MLEN.reduce((a, n, i) => [...a, a[i] + n], [0]);
export const FIRST_DATE = '2017-01-01';
const T0 = Date.parse(`${FIRST_DATE}T00:00:00Z`);

/** The columns the page asks for, and no others: the whole table is ten times the size. */
export const COLUMNS = [
    'temp_max_f',
    'temp_min_f',
    'precipitation_in',
    'wind_gust_max_mph',
    'cloud_cover_avg_pct',
    'wind_dir_dominant_deg',
    'solar_radiation_mj_m2',
    'snow_depth_in',
] as const;
export type Row = { date: string } & Partial<Record<(typeof COLUMNS)[number], number | string | null>>;

/** The communities whose temperatures are corrected with a weather station; the others with Daymet (temperature-correction.json). */
export const STATION_TOWNS = ['Barstow', 'Big Bear City', 'Joshua Tree', 'Palmdale', 'Spring Valley Lake', 'Victorville', 'Yermo'];

export interface Day {
    /** Day number from January 1, 2017. */
    i: number;
    y: number;
    m: number;
    d: number;
    /** Day of the week, Sunday 0. */
    w: number;
    slot: number;
}
/** A count by month and over the year, on average, in complete years. */
export interface PerYear {
    year: number;
    by: number[];
}

// ---- small sums ---------------------------------------------------------------------------------------------------------------
export const known = (v: number) => !Number.isNaN(v);
export const sum = (a: number[]) => a.reduce((s, v) => s + v, 0);
export const mean = (a: number[]) => sum(a) / a.length;
export function quantile(a: number[], q: number): number {
    const s = [...a].sort((x, y) => x - y);
    const p = (s.length - 1) * q;
    const lo = Math.floor(p);
    return s[lo] + (s[Math.min(lo + 1, s.length - 1)] - s[lo]) * (p - lo);
}
const smooth = (a: number[], half: number) =>
    a.map((_, i) => {
        let s = 0;
        for (let k = -half; k <= half; k++) s += a[(i + k + a.length) % a.length];
        return s / (2 * half + 1);
    });

// ---- dates --------------------------------------------------------------------------------------------------------------------
export function monthOf(slot: number): number {
    let m = 0;
    while (slot >= MSTART[m + 1]) m++;
    return m;
}
export const slotOf = (m: number, d: number) => MSTART[m] + d - 1;
/** "June 1" */
export const slotDate = (slot: number) => `${MONTHS[monthOf(slot)]} ${slot - MSTART[monthOf(slot)] + 1}`;
/** "Jun 1" */
export const slotShort = (slot: number) => `${M[monthOf(slot)]} ${slot - MSTART[monthOf(slot)] + 1}`;
export const longDate = (d: Day) => `${WEEKDAYS[d.w]}, ${MONTHS[d.m]} ${d.d}, ${d.y}`;
/** Days between two slots, the short way round the year. */
export const apart = (a: number, b: number) => Math.min((a - b + 366) % 366, (b - a + 366) % 366);

// ---- words for numbers ----------------------------------------------------------------------------------------------------------
export const deg = (v: number) => `${Math.round(v)}°`;
export const inches = (v: number) => (v < 0.005 ? '0' : v < 0.095 ? v.toFixed(2) : v.toFixed(1));
export const signed = (v: number) => (Math.abs(v) < 0.05 ? '0.0°' : `${v > 0 ? '+' : '−'}${Math.abs(v).toFixed(1)}°`);
export const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
export const list = (a: string[]) => (a.length < 2 ? a.join('') : `${a.slice(0, -1).join(', ')} and ${a[a.length - 1]}`);
const COUNT = ['none', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];
export const count = (n: number) => COUNT[n] ?? String(n);

export interface Town {
    name: string;
    lat: number;
    lon: number;
    /** Corrected with a weather station rather than with Daymet. */
    station: boolean;
    days: Day[];
    years: number[];
    /** The years that are over. */
    full: number[];
    firstYear: number;
    lastYear: number;
    /** "2017 to 2025": the years behind what is usual. */
    span: string;
    /** Rain seasons and winters, October to September, named for the year they end in; the last may not be over. */
    seasons: number[];
    hi: number[];
    lo: number[];
    rain: number[];
    gust: number[];
    cloud: number[];
    dir: number[];
    solar: number[];
    snow: number[];
    /** The usual high and low for each slot. */
    uHi: number[];
    uLo: number[];
    /** Below and above these a day's middle temperature is unusually cool or warm for the date. */
    p10: number[];
    p90: number[];
    /** How far each day's middle temperature was from the average for the date. */
    off: number[];
    /** 1 unusually warm for the date, -1 unusually cool, 0 neither. */
    state: number[];
    /** The scale that holds every temperature. */
    min: number;
    max: number;
    hot: PerYear;
    cold: PerYear;
    gusty: PerYear;
    clear: PerYear;
    wet: PerYear;
    /** The share of a year's rain that falls on its ten wettest days. */
    topTen: number;
}

export function indexOf(t: Pick<Town, 'days'>, y: number, slot: number): number {
    const m = monthOf(slot);
    const i = (Date.UTC(y, m, slot - MSTART[m] + 1) - T0) / 864e5;
    return t.days[i]?.m === m && t.days[i].y === y ? i : -1;
}

/** Days a year that pass a test, and the same by month, over the complete years. */
export function perYear(t: Pick<Town, 'days' | 'full' | 'lastYear'>, test: (i: number) => boolean): PerYear {
    const by = Array<number>(12).fill(0);
    for (const d of t.days) if (d.y < t.lastYear && test(d.i)) by[d.m] += 1 / t.full.length;
    return { year: sum(by), by };
}

/** Values by day for one community. Null when there are too few days to say what is usual (less than one complete year). */
export function makeTown(place: { name: string; lat: number; lon: number }, rows: Row[]): Town | null {
    const kept = rows.filter((r) => r.date >= FIRST_DATE && r.temp_max_f !== null && r.temp_max_f !== undefined);
    if (!kept.length) return null;
    const last = kept.reduce((a, r) => (r.date > a ? r.date : a), FIRST_DATE);
    const n = Math.round((Date.parse(`${last.slice(0, 10)}T00:00:00Z`) - T0) / 864e5) + 1;
    const days = Array.from({ length: n }, (_, i): Day => {
        const d = new Date(T0 + i * 864e5);
        return { i, y: d.getUTCFullYear(), m: d.getUTCMonth(), d: d.getUTCDate(), w: d.getUTCDay(), slot: slotOf(d.getUTCMonth(), d.getUTCDate()) };
    });
    const column = (name: (typeof COLUMNS)[number]) => {
        const out = Array<number>(n).fill(NaN);
        for (const r of rows) {
            const i = Math.round((Date.parse(`${r.date.slice(0, 10)}T00:00:00Z`) - T0) / 864e5);
            const v = r[name];
            if (i >= 0 && i < n && v !== null && v !== undefined && v !== '') out[i] = Number(v);
        }
        return out;
    };
    const hi = column('temp_max_f');
    const lo = column('temp_min_f');
    const rain = column('precipitation_in');
    const gust = column('wind_gust_max_mph');
    const cloud = column('cloud_cover_avg_pct');

    const firstYear = days[0].y;
    const lastYear = days[n - 1].y;
    const years = Array.from({ length: lastYear - firstYear + 1 }, (_, k) => firstYear + k);
    const full = years.slice(0, -1);
    if (!full.length) return null;
    const base = { days, full, lastYear };

    // What is usual for each date: the days within a week either side of it, in every complete year.
    const on = Array.from({ length: 366 }, (): number[] => []);
    for (const d of days) if (d.y < lastYear && known(hi[d.i]) && known(lo[d.i])) on[d.slot].push(d.i);
    const pool = on.map((_, s) => Array.from({ length: 15 }, (_, k) => on[(s + k - 7 + 366) % 366]).flat());
    const usual = (f: (i: number) => number, q: number) =>
        smooth(
            pool.map((p) => quantile(p.map(f), q)),
            7,
        );
    const mid = (i: number) => (hi[i] + lo[i]) / 2;
    const uMean = smooth(
        pool.map((p) => mean(p.map(mid))),
        7,
    );
    const p10 = usual(mid, 0.1);
    const p90 = usual(mid, 0.9);

    const wetBy = M.map((_, m) => sum(days.filter((d) => d.y < lastYear && d.m === m).map((d) => rain[d.i] || 0)) / full.length);
    // Cloud cover is missing on some days, so clear days are a share of the days that have it.
    const clearBy = M.map((_, m) => {
        const has = days.filter((d) => d.y < lastYear && d.m === m && known(cloud[d.i]));
        return has.length ? (has.filter((d) => cloud[d.i] < 30 && !(rain[d.i] >= 0.01)).length / has.length) * (m === 1 ? 28.25 : MLEN[m]) : 0;
    });

    return {
        ...place,
        station: STATION_TOWNS.includes(place.name),
        days,
        years,
        full,
        firstYear,
        lastYear,
        span: full.length > 1 ? `${firstYear} to ${full[full.length - 1]}` : String(firstYear),
        seasons: [...years.slice(1), ...(days[n - 1].m >= 9 ? [lastYear + 1] : [])],
        hi,
        lo,
        rain,
        gust,
        cloud,
        dir: column('wind_dir_dominant_deg'),
        solar: column('solar_radiation_mj_m2'),
        snow: column('snow_depth_in'),
        uHi: usual((i) => hi[i], 0.5),
        uLo: usual((i) => lo[i], 0.5),
        p10,
        p90,
        off: days.map((d) => mid(d.i) - uMean[d.slot]),
        state: days.map((d) => (mid(d.i) > p90[d.slot] ? 1 : mid(d.i) < p10[d.slot] ? -1 : 0)),
        min: Math.floor((Math.min(...lo.filter(known)) - 1) / 10) * 10,
        max: Math.ceil((Math.max(...hi.filter(known)) + 1) / 10) * 10,
        hot: perYear(base, (i) => hi[i] >= 100),
        cold: perYear(base, (i) => lo[i] <= 32),
        gusty: perYear(base, (i) => gust[i] >= 40),
        clear: { year: sum(clearBy), by: clearBy },
        wet: { year: sum(wetBy), by: wetBy },
        topTen: mean(
            full.map((y) => {
                const r = days
                    .filter((d) => d.y === y)
                    .map((d) => rain[d.i] || 0)
                    .sort((a, b) => b - a);
                return sum(r) ? sum(r.slice(0, 10)) / sum(r) : 1;
            }),
        ),
    };
}

/** The days within a week either side of a date, in the complete years. */
export const around = (t: Town, slot: number) =>
    t.days.filter((d) => d.y < t.lastYear && apart(d.slot, slot) <= 7 && known(t.hi[d.i]) && known(t.lo[d.i])).map((d) => d.i);

/** The shortest run of months that holds at least 65 percent of something, or nothing when that takes more than half the year. */
export function peak(by: number[]): string {
    const all = sum(by);
    if (!all) return '';
    for (let n = 1; n <= 6; n++) {
        let best = 0;
        let at = 0;
        for (let m = 0; m < 12; m++) {
            const v = sum(Array.from({ length: n }, (_, k) => by[(m + k) % 12]));
            if (v > best) [best, at] = [v, m];
        }
        const end = MONTHS[(at + n - 1) % 12];
        if (best >= 0.65 * all) return `, mostly ${n === 1 ? `in ${end}` : n === 2 ? `${MONTHS[at]} and ${end}` : `${MONTHS[at]} to ${end}`}`;
    }
    return '';
}

/** Month numbers in order, written with runs of three or more as "May to October". */
export function runs(ms: number[], names: string[] = MONTHS): string {
    const out: string[] = [];
    for (let i = 0; i < ms.length; ) {
        let j = i;
        while (ms[j + 1] === ms[j] + 1) j++;
        if (j - i >= 2) out.push(`${names[ms[i]]} to ${names[ms[j]]}`);
        else for (let k = i; k <= j; k++) out.push(names[ms[k]]);
        i = j + 1;
    }
    return list(out);
}

export const seasonDays = (t: Town, y: number) => t.days.filter((d) => (d.m >= 9 ? d.y + 1 : d.y) === y);
export const seasonName = (y: number) => `${y - 1} to ${y}`;
export const seasonShort = (y: number) => `${y - 1}–${String(y).slice(2)}`;
/** Days since October 1. */
export const fromOct = (slot: number) => (slot - MSTART[9] + 366) % 366;

/** What a chart says about one day when it is pointed at. */
export function dayLines(t: Town, d: Day): string[] {
    const state =
        t.state[d.i] > 0 ? 'Unusually warm for the date' : t.state[d.i] < 0 ? 'Unusually cool for the date' : 'In the usual range for the date';
    return [
        `High ${deg(t.hi[d.i])}, low ${deg(t.lo[d.i])}`,
        `Usual: ${deg(t.uHi[d.slot])} and ${deg(t.uLo[d.slot])}`,
        `${state} (${signed(t.off[d.i])})`,
        `${t.rain[d.i] >= 0.01 ? `Rain ${inches(t.rain[d.i])} in` : 'Dry'}${known(t.gust[d.i]) ? `. Strongest gust ${Math.round(t.gust[d.i])} mph` : ''}`,
    ];
}

/** The dates on which each year first or last passes a mark: freezing in spring and fall, and the hottest mark most years reach. */
export function marks(t: Town) {
    const per = (test: (i: number) => boolean, half: 0 | 1 | 2, last: boolean) =>
        t.full.flatMap((y) => {
            const a = t.days.filter((d) => d.y === y && (half === 0 || (half === 1 ? d.m < 6 : d.m > 5)) && test(d.i));
            return a.length ? [a[last ? a.length - 1 : 0].slot] : [];
        });
    const most = Math.ceil(t.full.length * 0.75);
    const freezes = (i: number) => t.lo[i] <= 32;
    const hottest = [100, 90, 80].find((v) => per((i) => t.hi[i] >= v, 0, false).length >= most) ?? 80;
    const hot = (i: number) => t.hi[i] >= hottest;
    const all: Array<[string, number[], 'warm' | 'cool']> = [
        ['Last freezing night of spring', per(freezes, 1, true), 'cool'],
        [`First day of ${hottest}°`, per(hot, 0, false), 'warm'],
        [`Last day of ${hottest}°`, per(hot, 0, true), 'warm'],
        ['First freezing night of fall', per(freezes, 2, false), 'cool'],
    ];
    return all
        .filter(([, a]) => a.length >= most)
        .map(([label, a, tone]) => ({
            label,
            tone,
            years: a.length,
            mid: Math.round(quantile(a, 0.5)),
            first: Math.min(...a),
            last: Math.max(...a),
        }));
}
