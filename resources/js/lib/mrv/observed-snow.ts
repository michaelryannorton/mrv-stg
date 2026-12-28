/**
 * Snowfall measured at the Big Bear Lake station, for Big Bear City on Weather by Town: the cards and the chart of one bar for each
 * winter. The figures come from the app's snow summary (App\Services\Weather\SnowSummary).
 */
import type { ChartConfiguration } from 'chart.js';
import { fetchJson, MRV_API_BASE, type FetchLike } from './api';
import { PALETTE } from './chart-theme';
import { type StatCardData } from './earthquakes';

type Cfg = ChartConfiguration<any, any, any>; // eslint-disable-line @typescript-eslint/no-explicit-any

export const OBSERVED_SNOW_CITY = 'Big Bear City';
export const OBSERVED_SNOW_URL = `${MRV_API_BASE}/snow_summary.php?from_year=2017`;

export interface ObservedSnow {
    seasons: Array<{
        season: string;
        snowfall_in: number;
        complete: boolean;
        in_progress?: boolean;
        days_reported: number;
        days_expected: number;
    }>;
    records: { snowfall_in_a_day: { inches: number; date: string }; snow_depth_in: { inches: number; date: string } };
}

const fmtDay = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

export function observedSnowCards(observed: ObservedSnow): StatCardData[] {
    const seasons = observed.seasons;
    const complete = seasons.filter((s) => s.complete);
    const snowiest = complete.reduce((a, b) => (b.snowfall_in > a.snowfall_in ? b : a));
    const avg = complete.reduce((sum, s) => sum + s.snowfall_in, 0) / complete.length;
    const day = observed.records.snowfall_in_a_day;
    const depth = observed.records.snow_depth_in;

    return [
        {
            label: 'Snowiest Winter',
            value: `${snowiest.snowfall_in.toFixed(0)} in`,
            sub: `${snowiest.season}, of ${complete.length} winters with a full record`,
        },
        { label: 'Average Winter', value: `${avg.toFixed(0)} in`, sub: `of snowfall, across those ${complete.length} winters` },
        { label: 'Most in One Day', value: `${day.inches.toFixed(1)} in`, sub: fmtDay(day.date) },
        { label: 'Deepest Snow on the Ground', value: `${depth.inches.toFixed(0)} in`, sub: fmtDay(depth.date) },
    ];
}

export function snowSeasonsChart(observed: ObservedSnow): Cfg {
    const seasons = observed.seasons;
    const solid = PALETTE.sky;
    const light = `${PALETTE.sky}66`; // the same blue at 40% opacity (an 8-digit hex color)

    return {
        type: 'bar',
        data: {
            labels: seasons.map((s) => s.season),
            datasets: [
                {
                    label: 'Snowfall (in)',
                    data: seasons.map((s) => s.snowfall_in),
                    backgroundColor: seasons.map((s) => (s.complete ? solid : light)),
                    borderRadius: 2,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { title: { display: true, text: 'inches of snowfall' }, beginAtZero: true },
                x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: (items: Array<{ label: string }>) => `Winter ${items[0].label}`,
                        label: (ctx: { parsed: { y: number } }) => `${ctx.parsed.y} in of snowfall`,
                        afterLabel: (ctx: { dataIndex: number }) => {
                            const s = seasons[ctx.dataIndex];
                            const reported = `${s.days_reported} of ${s.days_expected} days reported`;

                            return s.in_progress ? `Still in progress; ${reported}` : s.complete ? reported : `Incomplete record; ${reported}`;
                        },
                    },
                },
            },
        },
    };
}

let observedSnowPromise: Promise<ObservedSnow> | null = null;

/** The observed snow data, fetched once per visit; a failure is forgotten so a later visit to the city retries. */
export function loadObservedSnow(fetchImpl?: FetchLike): Promise<ObservedSnow> {
    if (!observedSnowPromise) {
        observedSnowPromise = fetchJson<ObservedSnow>(OBSERVED_SNOW_URL, fetchImpl, (status) => `HTTP ${status}`)
            .then((data) => {
                if (!data.seasons || !data.seasons.length) throw new Error('no observed snow data');

                return data;
            })
            .catch((err) => {
                observedSnowPromise = null;
                throw err;
            });
    }

    return observedSnowPromise;
}

/** For tests: forget the fetched observed snow data. */
export function resetObservedSnow(): void {
    observedSnowPromise = null;
}
