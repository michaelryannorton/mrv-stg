/* eslint-disable @typescript-eslint/no-explicit-any -- the saved responses are untyped JSON */
import { describe, expect, it, vi } from 'vitest';
import {
    addCity,
    compareData,
    createCompareData,
    dailyChart,
    dayLabel,
    daysPerYear,
    glanceRows,
    monthlyPrecipitationChart,
    monthlyTemperatureChart,
    removeSlot,
    searchOf,
    seriesOf,
    setSlot,
    SLOT_COLORS,
    stateFromSearch,
    summaryText,
    type Series,
} from './compare';
import { readGolden } from './golden';
import { computeCityStats, METRICS } from './overview';
import { type DayRow } from './stats';
import { createWeatherData } from './weather-data';

const inputs = readGolden<any>('data-inputs.json.gz');
const NAMES = ['Barstow', 'Big Bear City', 'Hesperia', 'Phelan', 'Victorville'];
const day = (date: string, part: Partial<DayRow> = {}): DayRow => ({
    date,
    tmax: 80,
    tmin: 50,
    fmax: null,
    fmin: null,
    precip: 0,
    gust: 10,
    wx: 'Clear sky',
    ...part,
});

/** A server that answers as query.php does, from the saved responses. */
function server(calls: string[] = []) {
    return async (url: string) => {
        calls.push(url);
        const q = new URL(url, 'https://site.test').searchParams;
        const body =
            q.get('table') === 'cities'
                ? inputs.cities
                : inputs.weatherBase.filter((r: any) => String(r.city_id) === q.get('city_id') && r.date >= (q.get('from') as string));

        return { ok: true, status: 200, json: async () => body };
    };
}

describe('the choices', () => {
    it('come from the address, without unknown, repeated or surplus names', () => {
        const s = stateFromSearch('?cities=phelan,Nowhere,Phelan,Barstow&measure=low&range=30', NAMES);
        expect(s).toEqual({ slots: ['Phelan', 'Barstow', null, null], measure: 'low', range: '30' });
        expect(stateFromSearch(`?cities=${NAMES.join(',')}`, NAMES).slots).toEqual(NAMES.slice(0, 4));
        expect(stateFromSearch('?measure=x&range=5', NAMES)).toMatchObject({ measure: 'high', range: '90' });
    });

    it('are filled up to two communities', () => {
        expect(stateFromSearch('', NAMES).slots).toEqual(['Victorville', 'Big Bear City', null, null]);
        expect(stateFromSearch('?cities=Big Bear City', NAMES).slots).toEqual(['Big Bear City', 'Victorville', null, null]);
        expect(stateFromSearch('', ['Barstow', 'Phelan']).slots).toEqual(['Barstow', 'Phelan', null, null]);
    });

    it('go back into the address and are read the same', () => {
        const s = stateFromSearch('?cities=Phelan,Big Bear City,Barstow&measure=low&range=365', NAMES);
        expect(stateFromSearch(`?${searchOf(s)}`, NAMES)).toEqual(s);
        expect(searchOf(stateFromSearch('', NAMES))).toBe('cities=Victorville%2CBig+Bear+City');
    });

    it('keep a community in its place, and so its color, while others change', () => {
        const three = addCity(['Phelan', 'Barstow', null, null], 'Hesperia');
        expect(three).toEqual(['Phelan', 'Barstow', 'Hesperia', null]);
        const without = removeSlot(three, 0);
        expect(without).toEqual([null, 'Barstow', 'Hesperia', null]);
        expect(removeSlot(without, 1)).toBe(without);
        expect(addCity(without, 'Victorville')).toEqual(['Victorville', 'Barstow', 'Hesperia', null]);
        expect(setSlot(three, 1, 'Hesperia')).toBe(three);
        expect(addCity(['a', 'b', 'c', 'd'], 'e')).toEqual(['a', 'b', 'c', 'd']);

        const rows = [day('2020-01-01')];
        const chart = monthlyTemperatureChart(seriesOf(without, { Barstow: rows, Hesperia: rows }), 'high');
        expect(chart.data.datasets.map((d: any) => [d.label, d.borderColor])).toEqual([
            ['Barstow', SLOT_COLORS[1]],
            ['Hesperia', SLOT_COLORS[2]],
        ]);
    });
});

describe('the data', () => {
    it('is asked for one community at a time, from 2017 on, once', async () => {
        const calls: string[] = [];
        const data = createCompareData(server(calls), '/data/v1');
        const rows = await data.rows('Victorville');
        await data.rows('Victorville');
        expect(calls).toHaveLength(2);
        expect(calls[1]).toMatch(/city_id=\d+&from=2017-01-01&/);
        expect(rows.length).toBeGreaterThan(0);
        expect(typeof rows[0].tmax).toBe('number');
    });

    it('is asked for again after a failure', async () => {
        let up = false;
        const good = server();
        const data = createCompareData(async (url) => (up ? good(url) : { ok: false, status: 503, json: async () => ({}) }), '/data/v1');
        await expect(data.rows('Victorville')).rejects.toThrow('503');
        up = true;
        expect((await data.rows('Victorville')).length).toBeGreaterThan(0);
        await expect(data.rows('Nowhere')).rejects.toThrow('Unknown');
        expect(compareData).toBeDefined();
    });
});

describe('the figures', () => {
    it('are the ones the Overview shows for the same communities', async () => {
        const all = createWeatherData({
            fetch: async (url) => ({
                ok: true,
                status: 200,
                json: async () => (url.includes('table=cities') ? inputs.cities : inputs.weatherBase),
            }),
            storage: () => ({ getItem: () => null, setItem() {} }),
            warn: vi.fn(),
        });
        const overview = computeCityStats((await all.load()).cities);
        const data = createCompareData(server(), '/data/v1');
        const names = overview.names
            .filter((n) => METRICS.summerHigh.compute(overview.stats[n].normals, overview.stats[n].summary) !== null)
            .slice(0, 4);
        expect(names.length).toBeGreaterThan(1);
        const series: Series[] = await Promise.all(names.map(async (name, slot) => ({ name, slot, rows: await data.rows(name) })));
        const table = glanceRows(series);
        names.forEach((name, i) => {
            const s = overview.stats[name];
            expect(table[0].cells[i].value).toBe(`${METRICS.summerHigh.compute(s.normals, s.summary)}°F`);
            expect(table[1].cells[i].value).toBe(`${METRICS.winterLow.compute(s.normals, s.summary) ?? '—'}°F`.replace('—°F', '—'));
            expect(table[5].cells[i].value).toBe(s.summary.avgAnnualPrecip === null ? '—' : `${s.summary.avgAnnualPrecip} in`);
            expect(table[7].cells[i]).toEqual({
                value: `${s.summary.records.hottest?.tmax}°F`,
                sub: dayLabel(s.summary.records.hottest?.date as string),
            });
        });
    });

    it('count days a year only over years that are nearly complete', () => {
        const year = (y: number, days: number, hot: number) =>
            Array.from({ length: days }, (_, i) => day(new Date(Date.UTC(y, 0, 1 + i)).toISOString().slice(0, 10), { tmax: i < hot ? 100 : 99.9 }));
        const rows = [...year(2021, 365, 10), ...year(2022, 365, 21), ...year(2023, 200, 200)];
        expect(daysPerYear(rows, (r) => (r.tmax as number) >= 100)).toBe(16);
        expect(daysPerYear(year(2023, 200, 200), () => true)).toBeNull();
    });

    it('name each day by its cloud cover, and leave the row empty where cloud cover is missing', async () => {
        const from = (row: Record<string, unknown>) =>
            createCompareData(async (url) => ({
                ok: true,
                status: 200,
                json: async () =>
                    url.includes('table=cities')
                        ? inputs.cities
                        : Array.from({ length: 365 }, (_, i) => ({ date: new Date(Date.UTC(2021, 0, 1 + i)).toISOString().slice(0, 10), ...row })),
            }));
        const cell = async (row: Record<string, unknown>) => {
            const table = glanceRows([{ name: 'Victorville', slot: 0, rows: await from(row).rows('Victorville') }]);

            return table.find((r) => r.label.startsWith('Clear'))?.cells[0].value;
        };
        expect(await cell({ weather_condition: 'Overcast', cloud_cover_avg_pct: '12.5' })).toBe('365');
        expect(await cell({ weather_condition: 'Overcast', cloud_cover_avg_pct: '30.0' })).toBe('0');
        expect(await cell({ weather_condition: 'Overcast' })).toBe('—');
    });

    it('say in words which community is hotter and which is wetter', () => {
        const months = (tmax: number, precip: number) =>
            Array.from({ length: 365 }, (_, i) => day(new Date(Date.UTC(2021, 0, 1 + i)).toISOString().slice(0, 10), { tmax, precip }));
        const a = { name: 'Barstow', slot: 0, rows: months(101.5, 0.01) };
        const b = { name: 'Phelan', slot: 1, rows: months(90, 0.02) };
        expect(summaryText([a, b])).toBe(
            'Summer days in Barstow are 11.5°F hotter on average than in Phelan. In a year Phelan gets 7.3 inches of rain and melted snow, and Barstow gets 3.7.',
        );
        expect(summaryText([a])).toBe('');
        expect(summaryText([a, { ...a, name: 'Twin' }])).toBe('');
    });
});

describe('the charts', () => {
    const a: Series = { name: 'A', slot: 0, rows: [day('2026-02-27'), day('2026-02-28', { tmax: 70 }), day('2026-03-02', { tmax: null })] };
    const b: Series = { name: 'B', slot: 3, rows: [day('2026-02-28', { tmin: 41 }), day('2026-03-01', { tmin: 42 })] };

    it('put the same dates under both lines, with a gap where a day is missing', () => {
        const chart = dailyChart([a, b], 'high', '30');
        expect(chart).toMatchObject({ first: '2026-02-01', last: '2026-03-02' });
        const { labels, datasets } = (chart as any).config.data;
        expect(labels).toHaveLength(30);
        expect(labels.slice(-4)).toEqual(['Feb 27, 2026', 'Feb 28, 2026', 'Mar 1, 2026', 'Mar 2, 2026']);
        expect(datasets[0].data.slice(-4)).toEqual([80, 70, null, null]);
        expect(datasets[1].data.slice(-4)).toEqual([null, 80, 80, null]);
        expect((dailyChart([a, b], 'low', '30') as any).config.data.datasets[1].data.slice(-3)).toEqual([41, 42, null]);
        expect(dailyChart([], 'high', '30')).toBeNull();
    });

    it('name the community and the unit in the tooltip', () => {
        const label = (cfg: any) => cfg.options.plugins.tooltip.callbacks.label({ dataset: { label: 'A' }, parsed: { y: 1.5 } });
        expect(label(monthlyTemperatureChart([a], 'high'))).toBe('A: 1.5°F');
        expect(label(monthlyPrecipitationChart([a]))).toBe('A: 1.5 in');
    });
});
