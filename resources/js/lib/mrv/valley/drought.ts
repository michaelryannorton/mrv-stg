/**
 * Drought in San Bernardino County, week by week since 2000 (U.S. Drought Monitor). The shares are cumulative as published:
 * "moderate" counts the land in moderate drought or worse.
 */
import { fetchJson, MRV_API_BASE, type FetchLike } from '../api';
import { MONTHS } from '../town/days';
import { longDay, monthNumber } from './model';

export const DRY: Array<[string, string]> = [
    ['Abnormally dry', '#F1E3B8'],
    ['Moderate', '#E9BE80'],
    ['Severe', '#D98942'],
    ['Extreme', '#B4481E'],
    ['Exceptional', '#6E1E0C'],
];
export interface Drought {
    dates: string[];
    /** For each of DRY, the percent of the county in it or worse, by week. */
    share: number[][];
    /** Weeks, first and last, in which half the county or more was in drought. */
    runs: Array<[number, number]>;
}
export function makeDrought(rows: Array<Record<string, unknown>>): Drought | null {
    if (!rows.length) return null;
    const sorted = [...rows].sort((a, b) => String(a.date).localeCompare(String(b.date)));
    const share = DRY.map((_, k) => sorted.map((r) => Number(r[`d${k}_pct`])));
    const runs: Array<[number, number]> = [];
    let from = -1;
    for (let i = 0; i <= sorted.length; i++) {
        const on = i < sorted.length && share[1][i] >= 50;
        if (on && from < 0) from = i;
        if (!on && from >= 0) {
            runs.push([from, i - 1]);
            from = -1;
        }
    }

    return { dates: sorted.map((r) => String(r.date).slice(0, 10)), share, runs };
}
export const fetchDrought = (fetchImpl?: FetchLike) =>
    fetchJson<Array<Record<string, unknown>>>(
        `${MRV_API_BASE}/query.php?table=drought_weekly&columns=date,d0_pct,d1_pct,d2_pct,d3_pct,d4_pct&from=2000-01-01&limit=5000`,
        fetchImpl,
    ).then(makeDrought);

export const yearsLong = ([a, b]: [number, number]) => (b - a + 1) / 52.18;
export function droughtWords(d: Drought): string {
    const last = d.dates.length - 1;
    const now = Math.round(d.share[1][last]);
    const open = d.runs.find((r) => r[1] === last);
    const weeks = open ? open[1] - open[0] + 1 : 0;
    const part = Math.round((100 * d.share[1].filter((v) => v >= 50).length) / d.dates.length);
    const month = (i: number) => `${MONTHS[monthNumber(d.dates[i])]} ${d.dates[i].slice(0, 4)}`;
    const long = d.runs.length ? d.runs.reduce((a, b) => (b[1] - b[0] > a[1] - a[0] ? b : a)) : null;

    return [
        `**${now ? `${now}%` : 'None'} of San Bernardino County was in drought on ${longDay(d.dates[last])}.**`,
        weeks > 1 ? `Half or more has been for ${weeks} weeks.` : '',
        `Since ${d.dates[0].slice(0, 4)}, at least half the county has been in drought ${part}% of the time.`,
        long ? `The longest stretch ran from ${month(long[0])} to ${month(long[1])}.` : '',
    ]
        .filter(Boolean)
        .join(' ');
}
export const weekLines = (d: Drought, i: number) =>
    DRY.map(([name], k) => `${Math.round(d.share[k][i])}% ${k ? `${name.toLowerCase()} drought` : 'abnormally dry'}${k < 4 ? ' or worse' : ''}`);
