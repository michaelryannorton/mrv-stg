/**
 * Averages by community that Compare Cities shows (its figures are held to these in compare.test.ts). They came from the old
 * Overview (public_html/js/overview.js), which the page "Weather across the valley" (lib/mrv/valley/) replaced on 2026-12-28.
 */
import { computeAnnualSummary, computeMonthlyNormals, excludeYear, mean } from './stats';
import type { BaseRow, CityData } from './weather-data';

type Normals = ReturnType<typeof computeMonthlyNormals>;
type Summary = ReturnType<typeof computeAnnualSummary>;

export interface CityStat {
    normals: Normals;
    summary: Summary;
    rows: BaseRow[];
    lat: number | null;
    lon: number | null;
}

export interface Metric {
    label: string;
    unit: string;
    compute: (normals: Normals, summary: Summary) => number | null;
}

export const METRICS: Record<string, Metric> = {
    summerHigh: { label: 'Avg. Summer High', unit: '°F', compute: (n) => mean([n[5].avgTmax, n[6].avgTmax, n[7].avgTmax]) },
    winterLow: { label: 'Avg. Winter Low', unit: '°F', compute: (n) => mean([n[11].avgTmin, n[0].avgTmin, n[1].avgTmin]) },
    annualPrecip: { label: 'Avg. Annual Precip', unit: 'in', compute: (_n, s) => s.avgAnnualPrecip },
};

/** Per-city summaries, computed once. 2016 only has data from July 17 onward, so it is excluded everywhere to avoid partial-year skew. */
export function computeCityStats(cities: Record<string, CityData>): { names: string[]; stats: Record<string, CityStat> } {
    const names = Object.keys(cities).sort();
    const stats: Record<string, CityStat> = {};
    for (const name of names) {
        const rows = excludeYear(cities[name].rows, 2016);
        stats[name] = {
            normals: computeMonthlyNormals(rows),
            summary: computeAnnualSummary(rows),
            rows,
            lat: cities[name].lat,
            lon: cities[name].lon,
        };
    }
    return { names, stats };
}
