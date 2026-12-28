import { describe, expect, it } from 'vitest';
import { makeTown, slotOf, type Row, type Town } from '../town/days';
import { makeWeek, type ValleyTown, type WeekAnswer } from '../valley/model';
import {
    addTown,
    apartOf,
    choicesFrom,
    chosen,
    daysOf,
    endOf,
    endsOf,
    INKS,
    layLabels,
    placed,
    removeSlot,
    SCALES,
    searchOf,
    setSlot,
    tally,
    twins,
    warmAs,
    windowOf,
    type Side,
} from './model';
import {
    about,
    alikeWords,
    backWords,
    between,
    oftenWords,
    rainWords,
    rangeWords,
    scaleWords,
    throughWords,
    topWords,
    weekWords,
    wetWords,
} from './words';

const NAMES = ['Barstow', 'Big Bear City', 'Hesperia', 'Redlands', 'Victorville'];
const twelve = (v: number) => Array<number>(12).fill(v);
const valleyTown = (id: number, name: string, more: Partial<ValleyTown> = {}): ValleyTown => ({
    id,
    name,
    lat: 34.5,
    lon: -117.3,
    ft: 2700,
    group: 'desert',
    hi: twelve(80),
    lo: twelve(50),
    rain: twelve(0.5),
    gust: twelve(8),
    hot: 40,
    cold: 60,
    inches: 6,
    windy: 30,
    clear: 200,
    ...more,
});
/** Days from 2017 to the end of June 2020, with a high that follows the year: warmest on July 15. */
function history(name: string, base: number, swing: number, rainOn: (i: number) => boolean = () => false): Town {
    const rows: Row[] = [];
    for (let i = 0, d = new Date(Date.UTC(2017, 0, 1)); d < new Date(Date.UTC(2020, 6, 1)); i++, d = new Date(d.getTime() + 864e5)) {
        const at = slotOf(d.getUTCMonth(), d.getUTCDate());
        const hi = base + swing * Math.cos(((at - 196) / 366) * 2 * Math.PI);
        rows.push({
            date: d.toISOString().slice(0, 10),
            temp_max_f: hi,
            temp_min_f: hi - 30,
            precipitation_in: rainOn(i) ? 0.5 : 0,
            wind_gust_max_mph: 20,
            cloud_cover_avg_pct: 10,
        } as unknown as Row);
    }

    return makeTown({ name, lat: 34.5, lon: -117.3 }, rows) as Town;
}
const side = (slot: number, name: string, town: Town, more: Partial<ValleyTown> = {}): Side => ({
    ...valleyTown(slot + 1, name, more),
    slot,
    ink: INKS[slot],
    town,
});
const low = history('Low', 80, 20, (i) => i % 10 === 0);
const high = history('High', 60, 20, (i) => i % 5 === 0);
const sides = [side(0, 'Low', low), side(1, 'High', high)];

describe('the choices', () => {
    it('reads the towns from the address, and fills up to two', () => {
        expect(chosen(choicesFrom('?cities=hesperia,Nowhere,Hesperia,Redlands', NAMES).slots)).toEqual(['Hesperia', 'Redlands']);
        expect(chosen(choicesFrom('', NAMES).slots)).toEqual(['Victorville', 'Big Bear City']);
        expect(chosen(choicesFrom('?cities=Big%20Bear%20City', NAMES).slots)).toEqual(['Big Bear City', 'Victorville']);
        expect(chosen(choicesFrom(`?cities=${NAMES.join(',')}`, NAMES).slots)).toHaveLength(4);
    });
    it('keeps what is not the usual choice in the address, and reads it back', () => {
        const c = choicesFrom('?cities=Redlands,Barstow&measure=rain&days=low&range=365&to=2024-02-29', NAMES);
        expect(c).toMatchObject({ measure: 'rain', side: 'low', range: '365', to: '2024-02-29' });
        expect(choicesFrom(`?${searchOf(c)}`, NAMES)).toEqual(c);
        expect(searchOf(choicesFrom('?measure=nonsense&range=7&to=yesterday', NAMES))).toBe('cities=Victorville,Big%20Bear%20City');
    });
    it('reads the addresses of the page before this one', () => {
        expect(choicesFrom('?cities=Barstow,Redlands&measure=low&range=30', NAMES)).toMatchObject({ measure: 'low', range: '30' });
    });
    it('keeps a town in its place, and so its color, while others come and go', () => {
        const three = addTown(choicesFrom('', NAMES).slots, 'Redlands');
        expect(three).toEqual(['Victorville', 'Big Bear City', 'Redlands', null]);
        const two = removeSlot(three, 0);
        expect(two).toEqual([null, 'Big Bear City', 'Redlands', null]);
        expect(removeSlot(two, 1)).toBe(two);
        expect(setSlot(two, 1, 'Redlands')).toBe(two);
        expect(addTown(two, 'Barstow')[0]).toBe('Barstow');
        const all = NAMES.map((n, i) => valleyTown(i, n));
        expect(placed(two, all).map((t) => [t.name, t.ink])).toEqual([
            ['Big Bear City', INKS[1]],
            ['Redlands', INKS[2]],
        ]);
    });
});

describe('an average year', () => {
    it('runs each line from the lowest town to the highest', () => {
        const all = [valleyTown(1, 'A', { hi: twelve(83) }), valleyTown(2, 'B', { hi: twelve(104), hot: 0 })];
        expect(endsOf(SCALES[0], all)).toEqual([80, 105]);
        expect(endsOf(SCALES[2], all)).toEqual([0, 40]);
        expect(endsOf(SCALES[6], [...all, valleyTown(3, 'C', { clear: null })])).toEqual([200, 210]);
    });
    it('moves labels aside, and stacks them when there is no room', () => {
        expect(
            layLabels(
                [
                    { x: 50, w: 40 },
                    { x: 200, w: 40 },
                ],
                300,
            ).map((l) => [l.left, l.row]),
        ).toEqual([
            [30, 0],
            [180, 0],
        ]);
        const near = layLabels(
            [
                { x: 100, w: 60 },
                { x: 120, w: 60 },
            ],
            300,
        );
        expect(near.every((l) => l.row === 0)).toBe(true);
        expect(near[1].left - near[0].left).toBeGreaterThanOrEqual(67);
        expect(
            layLabels(
                [
                    { x: 10, w: 90 },
                    { x: 12, w: 90 },
                    { x: 14, w: 90 },
                ],
                300,
            ).map((l) => l.row),
        ).toEqual([0, 1, 2]);
    });
    it('names towns that share a point of the weather model', () => {
        expect(twins([valleyTown(1, 'A'), valleyTown(2, 'B', { hi: twelve(70) }), valleyTown(3, 'C', { windy: 31 })])).toEqual([['A', 'B']]);
    });
    it('says the largest differences', () => {
        const who = placed(['A', 'B', null, null], [valleyTown(1, 'A'), valleyTown(2, 'B', { cold: 200, hot: 39 })]);
        expect(scaleWords(who, who)).toMatch(/^\*\*B has 140 more freezing nights\.\*\* /);
        const same = placed(['A', 'B', null, null], [valleyTown(1, 'A'), valleyTown(2, 'B')]);
        expect(scaleWords(same, same)).toMatch(/come to nearly the same/);
    });
});

describe('the top', () => {
    it('gives the way and the miles from one town to another', () => {
        const [miles, way] = between({ lat: 34.5, lon: -117.3 }, { lat: 35.5, lon: -117.3 });
        expect([Math.round(miles), way]).toEqual([69, 'north']);
        expect(between({ lat: 34.5, lon: -117.3 }, { lat: 34.5, lon: -118.3 })[1]).toBe('west');
    });
    it('puts rain in words', () => {
        expect([rainWords(6, 6.2), rainWords(6, 12.1), rainWords(6, 16), rainWords(6, 8), rainWords(8, 6)]).toEqual([
            'about as much rain and snow',
            'twice the rain and snow',
            'almost three times the rain and snow',
            '35% more rain and snow',
            '25% less rain and snow',
        ]);
    });
    it('compares two towns, and the ends of more', () => {
        const a = valleyTown(1, 'A');
        const b = valleyTown(2, 'B', { hi: twelve(60), lo: twelve(30), ft: 6700, lat: 34.3, inches: 12 });
        const c = valleyTown(3, 'C', { hi: twelve(70) });
        expect(topWords(placed(['A', 'B', null, null], [a, b]))).toBe(
            'B is 14 miles south of A and 4,000 feet higher. On average its days are about 20° cooler and its nights about 20° cooler, and it gets twice the rain and snow.',
        );
        expect(topWords(placed(['A', 'B', 'C', null], [a, b, c]))).toMatch(
            /^A has the warmest days and B the coolest, 20° apart on average\. B gets the most/,
        );
    });
});

describe('through the year', () => {
    it('says where the gap is, or that they trade places', () => {
        expect(throughWords(sides, 'high')).toMatch(/^\*\*The gap is widest in .*, when Low days are usually 20° warmer than in High\.\*\*/);
        const mild = side(1, 'Mild', history('Mild', 80, 5));
        expect(throughWords([sides[0], mild], 'high')).toMatch(/^\*\*They trade places\.\*\* (Low|Mild) has the warmer days by 15° in/);
        expect(throughWords([sides[0], sides[0]], 'low')).toMatch(/within 1° of each other all year/);
    });
    it('finds when a usual high comes back, also over the turn of the year', () => {
        const u = Array.from({ length: 366 }, (_, i) => 80 + 20 * Math.cos(((i - 196) / 366) * 2 * Math.PI));
        expect(warmAs(u, 120)).toEqual([]);
        expect(warmAs(Array(366).fill(80), 80)).toEqual([[0, 365]]);
        const spring = warmAs(u, 80);
        expect(spring.map(([a, b]) => Math.round((a + b) / 2))).toEqual([105, 288]);
        const [cold] = warmAs(u, 60.2);
        expect(cold[0]).toBeLessThan(13);
        expect(cold[1]).toBeGreaterThan(13);
        const newYear = Array.from({ length: 366 }, (_, i) => 60 + Math.min(i, 366 - i));
        const [turn, ...rest] = warmAs(newYear, 60);
        expect(rest).toEqual([]);
        expect(turn).toEqual([-1, 1]);
    });
    it('names a date, and a town that is never that warm', () => {
        expect([about(0), about(slotOf(4, 15)), about(365), about(-3)]).toEqual(['early January', 'mid-May', 'late December', 'late December']);
        expect(alikeWords(sides, 0, slotOf(6, 15))).toMatch(/High never is; its warmest usual high is 80°, in mid-July\./);
        expect(alikeWords(sides, 1, slotOf(6, 15))).toMatch(/Low is that warm in mid-April and mid-October\./);
    });
});

describe('how often', () => {
    it('counts the days of an average year, of the complete years', () => {
        const x = apartOf(low, high);
        expect(x.middle).toBeCloseTo(-20, 5);
        expect([Math.round(x.first), x.second]).toEqual([365, 0]);
        expect(Math.round(x.bars.reduce((a, b) => a + b, 0))).toBe(365);
        // High is wet on every fifth day and Low on every tenth, which are among them.
        expect(x.wet).toEqual([0, 37, 36]);
        expect(oftenWords('Low', 'High', x)).toBe('**High is cooler than Low on nearly every day.**');
        expect(rangeWords('High', x)).toMatch(/On 8 of 10 days High is about 20° cooler\./);
        expect(wetWords('Low', 'High', x.wet)).toMatch(/Of the wet days in High, Low is wet on 51%\./);
    });
    it('does not name a warmer town when there is none', () => {
        expect(oftenWords('A', 'B', { ...apartOf(low, high), middle: 0.3, first: 150, second: 200 })).toMatch(
            /^\*\*Neither has the warmer days as a rule\.\*\* B is/,
        );
    });
});

describe('look back', () => {
    const days = daysOf(sides);
    it('keeps the window inside the days there are', () => {
        expect(windowOf({ range: '30', to: null }, days)).toEqual({ at: days - 30, len: 30 });
        expect(windowOf({ range: '90', to: '2016-01-01' }, days).at).toBe(0);
        const w = windowOf({ range: '30', to: '2018-07-30' }, days);
        expect(endOf(w, days)).toBe('2018-07-30');
        expect(endOf(windowOf({ range: '30', to: '2031-01-01' }, days), days)).toBeNull();
    });
    it('sums up the dates and says who was warmer', () => {
        const w = windowOf({ range: '30', to: '2018-07-30' }, days);
        expect(tally(low, w)).toMatchObject({ rain: 1.5, gust: 20 });
        expect(backWords(sides, w, 'high')).toBe(
            '**July 1, 2018 to July 30, 2018.** Low had warmer days than High on each of the 30 dates, by 20° on average.',
        );
    });
});

describe('this week', () => {
    const periods = (hi: number, rain: number) =>
        ['2026-12-28', '2026-12-29', '2026-12-30'].flatMap((d, i) => [
            { start: `${d}T06:00:00-08:00`, day: true, f: hi + i, rain: i === 1 ? rain : 0, short: '', gust: 20, wind: 10 },
            { start: `${d}T18:00:00-08:00`, day: false, f: hi - 20, rain: 0, short: '', gust: 10, wind: 10 },
        ]);
    const who = placed(['A', 'B', null, null], [valleyTown(1, 'A'), valleyTown(2, 'B')]);
    const week = (rainA: number, rainB: number) =>
        makeWeek(
            {
                from: '2026-12-28',
                towns: { 1: { forecast: periods(60, rainA), usual: [] }, 2: { forecast: periods(40, rainB), usual: [] } },
                alerts: [],
            } as unknown as WeekAnswer,
            who,
        );
    it('says the widest gap, and where rain is likely', () => {
        const words = (a: number, b: number) => {
            const w = week(a, b);
            return w ? weekWords(who, w) : '';
        };
        expect(words(0, 0)).toBe('**The widest gap in highs is 20°, today: 60° in A and 40° in B.** Rain is not likely in either of them.');
        expect(words(0, 80)).toMatch(/On Tuesday rain or snow is likely only in B\.$/);
        expect(words(90, 80)).toMatch(/Rain or snow is likely in both on Tuesday\.$/);
    });
});
