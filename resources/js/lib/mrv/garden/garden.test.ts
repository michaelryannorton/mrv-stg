import { describe, expect, it } from 'vitest';
import { slotOf } from '../town/days';
import {
    ahead,
    coldFor,
    CROPS,
    dateFrom,
    daysUp,
    forecastNights,
    makeGarden,
    nextArea,
    nextSowing,
    PLANTS,
    searchOf,
    settleArea,
    soaking,
    sowing,
    sowingSpans,
    tomatoHeat,
    waterFor,
    type GardenAnswer,
} from './model';
import {
    between,
    dateWords,
    frostNote,
    frostTable,
    frostWords,
    fruitWords,
    groundWords,
    rowWords,
    soakWords,
    sowTable,
    sowWords,
    tomatoWords,
    topWords,
    waterTable,
    waterWords,
    weekWords,
} from './words';

const at = (m: number, d: number) => slotOf(m - 1, d);
const flat = (v: number) => Array<number>(366).fill(v);
/** Warm from May to September, cold in winter. */
const seasons = (cold: number, mild: number, hot: number) =>
    Array.from({ length: 366 }, (_, d) => (d < at(3, 1) || d >= at(11, 15) ? cold : d >= at(6, 1) && d < at(9, 15) ? hot : mild));
const answer = (over: Partial<GardenAnswer> = {}): GardenAnswer => ({
    span: '2017 to 2020',
    last: '2021-03-01',
    years: [
        {
            y: 2017,
            nights: [
                [at(1, 5), 1],
                [at(1, 20), 1],
                [at(3, 10), 0],
                [at(11, 5), 0],
                [at(12, 10), 1],
            ],
        },
        {
            y: 2018,
            nights: [
                [at(1, 5), 1],
                [at(1, 20), 1],
                [at(4, 17), 0],
                [at(10, 20), 0],
                [at(12, 10), 1],
            ],
        },
        {
            y: 2019,
            nights: [
                [at(1, 5), 1],
                [at(1, 20), 1],
                [at(4, 2), 0],
                [at(11, 1), 0],
                [at(12, 10), 1],
            ],
        },
        {
            y: 2020,
            nights: [
                [at(1, 5), 1],
                [at(1, 20), 1],
                [at(3, 28), 0],
                [at(11, 9), 0],
                [at(12, 10), 1],
            ],
        },
    ],
    winters: [900, 1100, 1300],
    heat: seasons(60, 80, 98),
    soil: seasons(45, 66, 88),
    use: flat(0.2),
    rain: flat(0.02),
    ground: { name: 'Victorville', kinds: { sand: 0.6, 'sandy loam': 0.38, loam: 0.02 }, ph: 7.9, holds: 1, om: 0.4, stop: 0, salt: 0, sodium: 0 },
    grounds: [{ ph: 7.9, holds: 1, om: 0.4, stop: 0 }],
    ...over,
});
const g = makeGarden('Victorville', answer());
const crop = (name: string) => CROPS.find((c) => c.name === name)!;

describe('frost', () => {
    it('takes the date by which it was over in all years but one, and the middle first night of fall', () => {
        expect(g.safe).toBe(at(4, 2));
        expect([g.usualFall, g.early]).toEqual([at(11, 1), at(10, 20)]);
        expect([ahead(g, at(4, 1)), ahead(g, at(4, 2)), ahead(g, at(4, 17)), ahead(g, at(10, 20)), ahead(g, at(12, 1))]).toEqual([2, 1, 0, 1, 4]);
    });

    it('has a whole answer with an even and with an odd number of years, and in a town without frost', () => {
        const odd = makeGarden('X', answer({ years: answer().years.slice(0, 3) }));
        expect(odd.usualFall).toBe(at(11, 1));
        const none = makeGarden('Redlands', answer({ years: [2017, 2018, 2019].map((y) => ({ y, nights: [] })) }));
        expect([none.safe, none.usualFall]).toEqual([-1, 366]);
        expect(topWords(none)).toBe('Frost is rare in this record. 3 of the 3 years from 2017 to 2020 had no night at risk of it.');
        expect(frostWords(none, 50)).toBe('**After February 20, no spring frost risk in any of the 3 years.**');
        expect(frostNote(none)).toContain('No station near this town');
        expect(frostNote(g)).not.toContain('No station near this town');
    });

    it('says it the same way in the bar and the sentence', () => {
        expect(topWords(g)).toBe(
            'Wait until about April 2 to plant tomatoes, peppers and squash outside. By then frost risk was over in 3 of 4 years. It usually comes back around November 1.',
        );
        expect(dateWords(g, at(4, 1))).toBe('Frost risk still to come in 2 of 4 years · topsoil 66°');
        expect(frostWords(g, at(4, 1))).toBe(
            '**After April 1, frost risk came again in 2 of 4 years.** The latest night was April 17, in 2018. By April 2 it was over in 3 of 4.',
        );
        expect(frostWords(g, at(12, 1))).toBe(
            '**By December 1, the first frost risk of fall had come in each of the 4 years.** The earliest was October 20, in 2018.',
        );
        expect(frostTable(g).rows[0]).toEqual([2017, 'Mar 10', 'Nov 5', 239, 5, 3]);
    });

    it('counts the days between by the calendar', () => {
        expect([between({ y: 2019, spring: -1, fall: 366 }), between({ y: 2020, spring: -1, fall: 366 })]).toEqual([365, 366]);
        expect([between({ y: 2019, spring: at(2, 27), fall: at(3, 2) }), between({ y: 2020, spring: at(2, 27), fall: at(3, 2) })]).toEqual([2, 3]);
        expect(between({ y: 2019, spring: at(4, 1), fall: at(4, 3) })).toBe(1);
    });

    it('reads the nights of the forecast', () => {
        const p = (start: string, day: boolean, f: number) => ({ start, day, f, rain: 0, short: '', gust: 0 });
        const nights = forecastNights([
            p('2026-12-28T03:00:00-08:00', false, 20), // what is left of the night before
            p('2026-12-28T06:00:00-08:00', true, 57),
            p('2026-12-28T18:00:00-08:00', false, 36),
            p('2026-12-29T18:00:00-08:00', false, 31),
        ]);
        expect(nights).toEqual([
            { date: '2026-12-28', lo: 36 },
            { date: '2026-12-29', lo: 31 },
        ]);
        expect(weekWords(nights)).toBe(
            '**This week: frost risk on 1 of the next 2 nights.** The coldest is Tuesday night, 31°. Cover tender plants or bring them in.',
        );
        expect(weekWords(nights.slice(0, 1))).toBe('**This week: no frost in the forecast.** The coldest is Monday night, 36°.');
        expect(weekWords([])).toBe('The forecast is not available right now.');
    });
});

describe('sowing', () => {
    it('waits for frost, for warmth, and for enough days to ripen', () => {
        const t = crop('Tomatoes');
        expect([sowing(g, t, at(4, 1)), sowing(g, t, at(4, 2)), sowing(g, t, at(7, 1)), sowing(g, t, at(9, 10))]).toEqual([
            'frost',
            'best',
            'fair',
            'late',
        ]);
        const spinach = crop('Spinach');
        expect([sowing(g, spinach, at(1, 10)), sowing(g, spinach, at(2, 1)), sowing(g, spinach, at(5, 1)), sowing(g, spinach, at(7, 1))]).toEqual([
            'frost',
            'fair',
            'best',
            'hot',
        ]);
    });

    it('finds the days to come up between two warmths of the table', () => {
        expect(daysUp(makeGarden('X', answer({ soil: flat(68) })), crop('Lettuce'), 0)).toBeCloseTo(2.6);
        expect(daysUp(makeGarden('X', answer({ soil: flat(63.5) })), crop('Lettuce'), 0)).toBeCloseTo(3.25);
        expect(daysUp(makeGarden('X', answer({ soil: flat(104) })), crop('Lettuce'), 0)).toBeNull();
        expect(daysUp(g, crop('Pumpkins'), 0)).toBeNull();
        expect(rowWords(g, crop('Pumpkins'), at(7, 1), true)).toEqual({ text: 'yes', can: true });
        expect(rowWords(g, crop('Tomatoes'), at(1, 5), true)).toEqual({ text: 'frost', can: false });
    });

    it('joins a stretch that runs over the new year', () => {
        const mild = makeGarden('X', answer({ years: [2017, 2018].map((y) => ({ y, nights: [] })), soil: seasons(60, 60, 90) }));
        expect(sowingSpans(mild, crop('Lettuce'))).toEqual([[at(9, 15), at(5, 31)]]);
        expect(sowTable(mild).rows[0]).toEqual(['Lettuce', 'Sep 15 to May 31']);
    });

    it('names a whole group as one, and the next date when nothing can go in', () => {
        expect(sowWords(g, at(5, 1))).toMatch(
            /^\*\*On May 1 the topsoil is at its best for the 8 crops that take a light frost, tomatoes, peppers, sweet corn and cucumbers\.\*\*/,
        );
        const soon = nextSowing(g, at(1, 5))!;
        expect(sowing(g, crop('Lettuce'), soon)).toBe('fair');
        expect(sowWords(g, at(1, 5))).toBe(
            '**On January 5, nothing on this list is ready to sow outside.** The 8 crops that take a light frost can go in from about January 21.',
        );
        expect(tomatoHeat(g)).toEqual([at(6, 1), at(9, 14)]);
        expect(tomatoWords(g)).toContain('from June 1 to September 14');
    });
});

describe('water', () => {
    it('counts gallons a week for a plant and an area', () => {
        const w = waterFor(g, PLANTS[0], 100);
        expect(w.use[0]).toBeCloseTo(0.2 * 7 * 100 * 0.623);
        expect(w.covers).toBeCloseTo(0.1);
        expect(waterWords(w, at(5, 5))).toBe(
            '**Around May 5, 100 square feet of vegetables use about 87 gallons a week.** Rain gives about 9 then. Over a year rain covers 10% of what they use.',
        );
        expect(waterTable(w).rows).toHaveLength(12);
        expect(soaking(g)[0]).toBeCloseTo(2.5);
        expect(soakWords(g, 0)).toContain('In January: **about 3 days**.');
    });

    it('steps the area and keeps a typed one within bounds', () => {
        expect([
            nextArea(100, true),
            nextArea(100, false),
            nextArea(130, false),
            nextArea(25, false),
            nextArea(10, false),
            nextArea(20000, true),
        ]).toEqual([200, 50, 100, 25, 10, 20000]);
        expect([settleArea(0.2), settleArea(1e9), settleArea(12.6)]).toEqual([1, 99999, 13]);
    });
});

describe('fruit trees and soil', () => {
    it('holds the winters to what a tree needs', () => {
        expect([
            coldFor(g, { from: 600, to: 800 }).is,
            coldFor(g, { from: 800, to: 1200 }).is,
            coldFor(g, { from: 1200, to: 1500 }).is,
            coldFor(g, { from: 1400, to: 1500 }).is,
        ]).toEqual(['all', 'most', 'some', 'none']);
        expect(fruitWords(g)).toContain('Apples fall short in some winters');
        expect(fruitWords(makeGarden('X', answer({ winters: [100, 200] })))).toContain('too mild for most fruit trees');
    });

    it('describes the ground', () => {
        expect(groundWords(g.ground)).toBe(
            '**Most of it is sand and sandy loam, alkaline, with very little organic matter.** Sand drains fast, so water little and often.',
        );
        expect(groundWords({ ...g.ground, salt: 0.6, sodium: 0.5, stop: 0.3 })).toContain('60% of it is salty enough');
    });
});

describe('the address', () => {
    it('keeps the town, and the date when it is not today', () => {
        expect(searchOf('Big Bear City', at(5, 5), at(12, 28))).toBe('city=Big+Bear+City&date=05-05');
        expect(searchOf('Barstow', at(5, 5), at(5, 5))).toBe('city=Barstow');
        expect(['?date=05-05', '?date=02-29', '?date=02-30', '?date=13-01', '?date=5-5', ''].map(dateFrom)).toEqual([
            at(5, 5),
            59,
            null,
            null,
            null,
            null,
        ]);
    });
});
