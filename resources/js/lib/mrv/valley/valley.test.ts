import { describe, expect, it } from 'vitest';
import { droughtWords, makeDrought } from './drought';
import { fits, FITS, layMap, makeWeek, MEASURES, pile, slope, valueOf, wideOpen, type Choice, type ValleyTown, type WeekAnswer } from './model';
import { heightWords, mapWords, monthsWords, openingWords, pointsOf, tableOf, townWords } from './words';

const twelve = (v: number) => Array<number>(12).fill(v);
const town = (id: number, name: string, ft: number, high: number, more: Partial<ValleyTown> = {}): ValleyTown => ({
    id,
    name,
    lat: 34.2 + id / 10,
    lon: -117.8 + id / 5,
    ft,
    group: 'desert',
    hi: twelve(high),
    lo: twelve(high - 30),
    rain: twelve(1),
    gust: twelve(4),
    hot: 40,
    cold: 20,
    inches: 6,
    windy: 30,
    clear: 200,
    ...more,
});
const towns = [
    town(1, 'Yermo', 1000, 104),
    town(2, 'Hesperia', 3000, 96),
    town(3, 'Big Bear City', 7000, 80, { group: 'mountain', rain: twelve(3), hot: 0, cold: 150 }),
];
const period = (start: string, day: boolean, f: number, rain = 0, gust = 0, wind = 10) => ({
    start: `${start}:00-08:00`,
    day,
    f,
    rain,
    short: '',
    gust,
    wind,
});
/** Read on Monday, December 28, before dawn: a forecast from that night to Tuesday night, and the same with other degrees. */
const periods = (add = 0) => [
    period('2026-12-28T03:00', false, 30 + add),
    period('2026-12-28T06:00', true, 60 + add, 10, 0, 15),
    period('2026-12-28T18:00', false, 35 + add, 70, 25),
    period('2026-12-29T06:00', true, 50 + add, 80, 40),
    period('2026-12-29T18:00', false, 25 + add, 20),
];
const usual = Array.from({ length: 9 }, () => [58, 33] as [number, number]);
const answer = (list = periods): WeekAnswer => ({
    from: '2026-12-28',
    towns: { 1: { forecast: list(2), usual }, 2: { forecast: list(), usual }, 3: { forecast: list(-10), usual } },
    alerts: [],
});
const choice = (c: Partial<Choice> = {}): Choice => ({ mode: 'week', m: 'hi', date: '2026-12-28', month: 6, ...c });

describe('the week', () => {
    const week = makeWeek(answer(), towns)!;
    it('puts rain and wind on the dates Weather by Town does, and the night with the day before it', () => {
        expect(week.days).toEqual(['2026-12-28', '2026-12-29']);
        expect(week.nights).toEqual(['2026-12-28', '2026-12-29']);
        expect(week.at(2, '2026-12-28')).toEqual({ hi: 60, usual: 58, night: 35, rain: 10, gust: 15 });
        expect(week.at(2, '2026-12-29')).toEqual({ hi: 50, usual: 58, night: 25, rain: 80, gust: 40 });
    });
    it('in the evening has tonight, though today has no high left', () => {
        const evening = makeWeek(
            answer((add = 0) => periods(add).slice(2)),
            towns,
        )!;
        expect(evening.days).toEqual(['2026-12-29']);
        expect(evening.nights).toEqual(['2026-12-28', '2026-12-29']);
        expect(openingWords(towns, evening)).toContain("Tuesday's highs run from 40°");
    });
    it('shows a town without a forecast as having none, and says nothing when most have none', () => {
        const some = answer();
        some.towns[1].forecast = null;
        const w = makeWeek(some, towns)!;
        expect(valueOf(towns[0], choice(), w)).toBeNull();
        expect(pointsOf(towns, choice(), w)).toHaveLength(2);
        expect(townWords(towns[0], choice(), w)).toBe('No forecast just now');
        some.towns[2].forecast = null;
        expect(makeWeek(some, towns)).toBeNull();
    });
    it('is put in words', () => {
        const say = (c: Partial<Choice>) => mapWords(pointsOf(towns, choice(c), week), choice(c), week);
        expect(say({})).toBe("**Today's highs run from 50° in Big Bear City to 62° in Yermo.** That is about usual for the date.");
        expect(say({ date: '2026-12-29' })).toContain('Most towns are around 8° cooler than usual');
        expect(say({ m: 'lo' })).toBe('**Tonight falls to 25° in Big Bear City and 37° in Yermo.** 1 of the 3 towns falls to freezing.');
        expect(say({ m: 'rain', date: '2026-12-29' })).toContain('likely in every town on Tuesday');
        expect(say({ m: 'rain' })).toBe('**Little chance of rain anywhere today.**');
        expect(townWords(towns[1], choice(), week)).toBe('Today: high 60° (2° above usual), 10% chance of rain, wind to 15 mph, 35° tonight');
        expect(openingWords(towns, week)).toBe(
            "From the desert floor to Big Bear, 3 towns and more than a mile of height between them. Today's highs run from 50° in Big Bear City to 62° in Yermo. Rain or snow is likely in more than half the towns on Tuesday.",
        );
        expect(tableOf(towns, choice(), week).rows[1]).toEqual(['Hesperia', '3,000', '60°', '58°', '10%', '15', '35°']);
    });
});

describe('a usual year', () => {
    it('reads the month', () => {
        const c = choice({ mode: 'year' });
        const points = pointsOf(towns, c, null);
        expect(mapWords(points, c, null)).toBe('**A usual July day reaches 80° in Big Bear City and 104° in Yermo.**');
        expect(slope(points).k).toBeCloseTo(-4);
        expect(heightWords(points, c)).toBe('Each 1,000 feet higher is about 4° cooler.');
        expect(mapWords(points, choice(), null)).toContain('A usual July');
    });
    it('names the month furthest from usual, and what stations measured where that is known', () => {
        const words = monthsWords({ '2017-01': -3, '2023-06': -8, '2026-03': 15.2 });
        expect(words).toMatch(
            /^\*\*March 2026 was 15° warmer than usual across the valley\*\*, .* since 2017\. June 2023 was 8° cooler\. .*five weather stations/,
        );
        expect(monthsWords({ '2027-01': 1, '2027-02': -9 })).toBe(
            '**February 2027 was 9° cooler than usual across the valley**, the furthest from usual of any month since 2027. January 2027 was 1° warmer.',
        );
    });
});

describe('which towns would suit you', () => {
    it('keeps the towns inside every line', () => {
        const open = wideOpen(towns);
        expect(towns.filter((t) => fits(t, open))).toHaveLength(3);
        expect(towns.filter((t) => fits(t, { ...open, hot: [0, 10] })).map((t) => t.name)).toEqual(['Big Bear City']);
    });
    it('makes a line longer when a town passes its end', () => {
        expect(wideOpen([town(1, 'A', 1000, 100, { hot: 101 })]).hot).toEqual([0, 105]);
        expect(FITS[0].top).toBe(100);
    });
    it('piles dots so that none covers another', () => {
        expect(pile([10, 10, 12, 40], 10)).toEqual([0, 1, 2, 0]);
    });
});

describe('the map', () => {
    it.each([320, 600])('keeps marks inside and apart at %i wide', (width) => {
        const many = Array.from({ length: 36 }, (_, i) =>
            town(i, `Town ${i}`, 1000 + i * 100, 90, { lat: 34.0 + (i % 6) * 0.05, lon: -118 + Math.floor(i / 6) * 0.3 }),
        );
        const { marks, w, h, height } = layMap(many, width);
        for (const [i, a] of marks.entries()) {
            expect(a.x).toBeGreaterThan(w / 2);
            expect(a.x).toBeLessThan(width - w / 2);
            expect(a.y).toBeLessThan(height - h / 2);
            for (const b of marks.slice(i + 1)) expect(Math.abs(a.x - b.x) > w * 0.8 || Math.abs(a.y - b.y) > h * 0.8).toBe(true);
        }
    });
    it.each([270, 440, 441, 600, 800])('has shaded ground from edge to edge at %i wide', (width) => {
        // The real towns' west and east ends (Mojave and Joshua Tree), which set the scale.
        const ends = [town(1, 'Mojave', 2766, 99, { lat: 35.05, lon: -118.1739 }), town(2, 'Joshua Tree', 2746, 101, { lat: 34.13, lon: -116.3131 })];
        const { relief } = layMap(ends, width);
        expect(relief.x).toBeLessThanOrEqual(0);
        expect(relief.x + relief.width).toBeGreaterThanOrEqual(width);
    });
    it('has a color and words for every measure', () => {
        for (const mode of ['week', 'year'] as const)
            for (const m of Object.values(MEASURES[mode])) expect(m.color((m.ends[0] + m.ends[1]) / 2)).toMatch(/^#[0-9a-f]{6}$/);
    });
});

describe('drought', () => {
    const row = (date: string, d1: number) => ({ date, d0_pct: '100', d1_pct: String(d1), d2_pct: '0', d3_pct: '0', d4_pct: '0' });
    it('finds the stretches and says how it stands', () => {
        const d = makeDrought([row('2026-01-20', 60), row('2026-01-06', 80), row('2026-01-13', 10), row('2026-01-27', 55.4)])!;
        expect(d.runs).toEqual([
            [0, 0],
            [2, 3],
        ]);
        expect(droughtWords(d)).toBe(
            '**55% of San Bernardino County was in drought on January 27, 2026.** Half or more has been for 2 weeks. Since 2026, at least half the county has been in drought 75% of the time. The longest stretch ran from January 2026 to January 2026.',
        );
        expect(makeDrought([])).toBeNull();
    });
    it('says none when none is', () => {
        expect(droughtWords(makeDrought([row('2026-01-06', 0)])!)).toContain('**None of San Bernardino County');
    });
});
