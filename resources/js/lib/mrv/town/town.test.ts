import { describe, expect, it } from 'vitest';
import { rainSeasons } from './charts';
import { apart, around, fromOct, indexOf, makeTown, marks, peak, runs, slotOf, type Row, type Town } from './days';
import {
    compareTable,
    dayAt,
    dragDates,
    endSlot,
    firstLook,
    lookFacts,
    lookFromSearch,
    lookToSearch,
    lookWords,
    MOST,
    rangeName,
    readDate,
    settle,
    toggleYear,
    typeDate,
    withDates,
    withYears,
    yearName,
} from './look';
import { calendarDay, dayAt as dateAt, forecastDays, isoDay, odds, stationName, sunTimes, topWords, weekWords, type TownNow } from './now';
import { hasSnow, monthsWords, rainTable, rainWords, sunWords, temperatureWords, windWords } from './words';

const PLACE = { name: 'Victorville', lat: 34.5361, lon: -117.2911 };
const DAY = 864e5;
/** Days that follow the season: 60° at New Year, 100° at the start of July, each year a degree warmer than the one before. */
function rows(from: string, to: string, change: (r: Row, date: Date) => Partial<Row> = () => ({})): Row[] {
    const out: Row[] = [];
    for (let d = Date.parse(from); d <= Date.parse(to); d += DAY) {
        const date = new Date(d);
        const day = (d - Date.UTC(date.getUTCFullYear(), 0, 1)) / DAY;
        const high = 80 - 20 * Math.cos((day / 365) * 2 * Math.PI) + (date.getUTCFullYear() - 2017);
        const r: Row = {
            date: date.toISOString().slice(0, 10),
            temp_max_f: high.toFixed(1),
            temp_min_f: (high - 30).toFixed(1),
            precipitation_in: date.getUTCDate() === 1 ? '0.500' : '0.000',
            wind_gust_max_mph: date.getUTCMonth() === 3 ? '45.0' : '20.0',
            cloud_cover_avg_pct: 10,
            wind_dir_dominant_deg: 270,
            solar_radiation_mj_m2: '18.00',
            snow_depth_in: '0.0',
        };
        out.push({ ...r, ...change(r, date) });
    }
    return out;
}
const town = (to = '2026-10-12', change?: Parameters<typeof rows>[2]) => makeTown(PLACE, rows('2017-01-01', to, change)) as Town;
const t = town();

describe('days', () => {
    it('gives a date the same slot in every year, and none to February 29 in a year without one', () => {
        expect(slotOf(2, 1)).toBe(60);
        expect(t.days[indexOf(t, 2024, 59)]).toMatchObject({ m: 1, d: 29 });
        expect(indexOf(t, 2025, 59)).toBe(-1);
        expect(t.days[indexOf(t, 2025, 60)]).toMatchObject({ m: 2, d: 1 });
        expect(indexOf(t, 2026, 365)).toBe(-1);
        expect(apart(2, 364)).toBe(4);
        expect(fromOct(slotOf(9, 1))).toBe(0);
    });

    it('leaves a missing day out rather than counting it as zero', () => {
        const gap = town('2020-06-30', (r) => (r.date === '2018-07-04' ? { temp_max_f: null, temp_min_f: null } : {}));
        const i = indexOf(gap, 2018, slotOf(6, 4));
        expect(gap.hi[i]).toBeNaN();
        expect(gap.state[i]).toBe(0);
        expect(around(gap, slotOf(6, 4))).not.toContain(i);
        expect(gap.uHi.every(Number.isFinite)).toBe(true);
    });

    it('says what is usual from the years that are over', () => {
        expect(t.span).toBe('2017 to 2025');
        expect(t.full).toHaveLength(9);
        expect(Math.round(t.uHi[slotOf(6, 2)])).toBe(104);
        expect(town('2027-01-01').span).toBe('2017 to 2026');
    });

    it('has nothing to say without a complete year', () => {
        expect(makeTown(PLACE, [])).toBeNull();
        expect(makeTown(PLACE, rows('2017-01-01', '2017-12-31'))).toBeNull();
        expect(makeTown(PLACE, rows('2015-01-01', '2016-12-31'))).toBeNull();
    });

    it('names months in runs, and the months that hold most of something', () => {
        expect(runs([0, 4, 5, 6])).toBe('January and May to July');
        expect(runs([3, 4])).toBe('April and May');
        expect(peak([5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 5])).toBe(', mostly December and January');
        expect(peak(Array(12).fill(1))).toBe('');
    });

    it('finds the first and last dates of a kind', () => {
        const hot = marks(t).find((m) => m.label.startsWith('First day of'));
        expect(hot?.label).toBe('First day of 100°');
        expect(hot?.first).toBeLessThanOrEqual(hot?.mid as number);
    });
});

describe('look back', () => {
    const one = firstLook(t);

    it('starts on the current year, or on the last one in January', () => {
        expect(one.years).toEqual([2026]);
        expect(firstLook(town('2027-01-15')).years).toEqual([2026]);
        expect(firstLook(town('2027-02-15')).years).toEqual([2027]);
    });

    it('keeps a year its color while others come and go', () => {
        const three = toggleYear(toggleYear(one, 2020), 2018);
        expect(three.years).toEqual([2018, 2020, 2026]);
        const two = toggleYear(three, 2020);
        expect(two.inks[2026]).toBe(three.inks[2026]);
        expect(two.inks[2018]).toBe(three.inks[2018]);
        expect(new Set(Object.values(toggleYear(two, 2022).inks)).size).toBe(3);
    });

    it('holds at most ten years and at least one', () => {
        const later = town('2028-06-01');
        const all = withYears(firstLook(later), later.years);
        expect(later.years).toHaveLength(12);
        expect(all.years).toHaveLength(MOST);
        expect(all.years[0]).toBe(2019);
        expect(toggleYear(all, 2017)).toBe(all);
        expect(toggleYear(one, 2026)).toBe(one);
    });

    it('names dates across New Year for the year they end in', () => {
        const winter = withDates(one, slotOf(11, 1), 91);
        expect(rangeName(winter)).toBe('Winter');
        expect(yearName(winter, 2024)).toBe('2023–24');
        expect(t.days[dayAt(t, winter, 2024, 0)]).toMatchObject({ y: 2023, m: 11, d: 1 });
        expect(t.days[dayAt(t, winter, 2024, 90)]).toMatchObject({ y: 2024, m: 1, d: 29 });
    });

    it('compares years on the dates they share', () => {
        const l = withYears(one, [2025, 2026]);
        const f = lookFacts(t, l);
        expect(f.uneven).toBe(true);
        expect(lookWords(t, l, f)).toBe(
            '**2026 was the warmer of the two, 5.0° above usual.** 2025 was 4.0° above usual. Years are compared up to October 12, the last day they share.',
        );
        const table = compareTable(t, l, f, true);
        // The first of the month is wet: ten of them by October 12, in each year.
        expect(table.rows.map((r) => r[table.heads.indexOf('Rain, inches')])).toEqual(['5.0', '5.0']);
    });

    it('moves off a year that has no days in the dates', () => {
        const fall = withDates(one, slotOf(10, 1), 30);
        expect(settle(t, fall).years).toEqual([2025]);
        expect(settle(t, withYears(fall, [2020, 2026])).years).toEqual([2020]);
    });

    it('reads dates as people type them', () => {
        expect(readDate('June 1')).toEqual({ m: 5, d: 1, y: null });
        expect(readDate('6/1/24')).toEqual({ m: 5, d: 1, y: 2024 });
        expect(readDate('sept')).toEqual({ m: 8, d: null, y: null });
        for (const bad of ['', 'June 31', '13/1', 'soon', '0/4']) expect(readDate(bad)).toBeNull();
        const july = typeDate(t, typeDate(t, one, 'from', 'July') ?? one, 'to', 'Jul 2024');
        expect(july).toMatchObject({ from: slotOf(6, 1), len: 31, years: [2024] });
        expect(typeDate(t, one, 'to', 'soon')).toBeNull();
        const winter = typeDate(t, withDates(one, 0, 60), 'from', '12/10/2022') ?? one;
        expect(winter.years).toEqual([2023]);
        expect(rangeName(winter)).toBe('December 10 to February 28');
    });

    it('drags the block and its ends without going past the year', () => {
        const july = withDates(one, slotOf(6, 1), 31);
        expect(dragDates(july, 'move', 190, 390)).toMatchObject({ from: 335, len: 31 });
        expect(dragDates(july, 'a', 182, 300)).toMatchObject({ len: 3 });
        expect(endSlot(dragDates(july, 'b', 212, 222))).toBe(endSlot(july) + 10);
        expect(dragDates(one, 'new', 40.6, 10.2)).toMatchObject({ from: 10, len: 31 });
    });

    it('keeps its choices in the address', () => {
        const l = { ...withDates(withYears(one, [2020, 2024]), slotOf(11, 1), 91), side: 'lo' as const };
        const search = lookToSearch(t, l);
        expect(search).toBe('city=Victorville&years=2020,2024&from=12-01&to=02-29&show=lows');
        expect(lookFromSearch(t, search)).toMatchObject({ years: [2020, 2024], from: l.from, len: 91, side: 'lo' });
        expect(lookToSearch(t, one)).toBe('city=Victorville');
        expect(lookFromSearch(t, 'years=1999,abc&from=June&to=x')).toEqual(one);
    });

    it('does not take the years of an old City Explorer link for a choice', () => {
        expect(lookFromSearch(t, 'city=Victorville&range=2026&years=2024,2025,2026&metric=max').years).toEqual([2026]);
    });
});

describe('the forecast', () => {
    const period = (start: string, day: boolean, f: number, more = {}) => ({ start, day, f, rain: 0, short: 'Sunny', gust: 0, ...more });

    it('puts a night with the morning it ends on', () => {
        const days = forecastDays([
            period('2026-12-28T01:00:00-08:00', false, 29),
            period('2026-12-28T06:00:00-08:00', true, 59),
            period('2026-12-28T18:00:00-08:00', false, 37, { rain: 40 }),
            period('2026-12-29T06:00:00-08:00', true, 54),
            period('2026-12-29T18:00:00-08:00', false, 39),
        ]);
        expect(days.map((d) => [isoDay(d), d.lo, d.hi, d.rain])).toEqual([
            ['2026-12-28', 29, 59, 0],
            ['2026-12-29', 37, 54, 40],
        ]);
    });

    it('leaves the low open for today once the morning is past', () => {
        const days = forecastDays([period('2026-12-28T10:00:00-08:00', true, 59), period('2026-12-28T18:00:00-08:00', false, 37)]);
        expect(days).toHaveLength(1);
        expect(days[0].lo).toBeNull();
        expect(weekWords(t, days)).toContain('No freezing nights in the forecast.');
    });

    it('says what is usual when there is no forecast', () => {
        const today = calendarDay(2026, 11, 28);
        expect(forecastDays(null)).toEqual([]);
        expect(topWords(t, today, [])).toMatch(/^\*\*Around December 28, Victorville usually reaches 6\d° by day/);
    });

    it('names the cold, wet and windy days', () => {
        const periods: TownNow['forecast'] = [0, 1, 2].flatMap((n) => [
            period(`2026-12-${n + 20}T18:00:00-08:00`, false, n ? 40 : 30),
            period(`2026-12-${n + 21}T06:00:00-08:00`, true, 60, n === 2 ? { rain: 80, gust: 45 } : {}),
        ]);
        expect(weekWords(t, forecastDays(periods))).toMatch(
            /Freezing early on Monday\. Rain is most likely on Wednesday \(80%\)\. Gusts of 40 mph or more on Wednesday\.$/,
        );
    });

    it('knows the date in the valley and the times of the sun', () => {
        expect(isoDay(dateAt(new Date('2026-12-28T07:59:00Z')))).toBe('2026-12-27');
        const { rise, set } = sunTimes(PLACE, calendarDay(2026, 5, 21));
        // Naval Observatory times for Victorville: 5:36 AM and 8:03 PM, daylight time.
        expect(Math.abs(rise.getTime() - Date.parse('2026-06-21T12:36:00Z'))).toBeLessThan(3 * 6e4);
        expect(Math.abs(set.getTime() - Date.parse('2026-06-22T03:03:00Z'))).toBeLessThan(3 * 6e4);
    });

    it('writes station names as a person would', () => {
        expect(stationName('EW3060 Hesperia')).toBe('Hesperia');
        expect(stationName('Victorville, Southern California Logistics Airport')).toBe('Southern California Logistics Airport');
        expect(stationName('YUCCA VALLEY')).toBe('Yucca Valley');
    });
});

describe('sentences', () => {
    it('counts how often things happen around a date', () => {
        const july = odds(t, slotOf(6, 2));
        expect(july.map((o) => o.label)).toContain('Days that reach 100°');
        expect(july[0]).toMatchObject({ share: 0, words: 'none since 2017' });
        expect(odds(t, slotOf(0, 15)).map((o) => o.label)).not.toContain('Days that reach 100°');
    });

    it('does not count a rain season that is not over', () => {
        const seasons = rainSeasons(t);
        expect(seasons.map((s) => s.y)[0]).toBe(2018);
        // The season under way is there from its first day in October.
        expect(seasons.at(-1)?.y).toBe(2027);
        expect(town('2026-09-30').seasons.at(-1)).toBe(2026);
        const next = town('2027-02-01');
        const table = rainTable(next, rainSeasons(next));
        expect(table.rows.at(-2)?.[0]).toBe('2026 to 2027, so far');
        expect(rainWords(next, rainSeasons(next))).not.toContain('2026 to 2027');
    });

    it('has a sentence for every section, and leaves out what it does not know', () => {
        for (const words of [monthsWords(t), windWords(t), sunWords(t), temperatureWords(t)]) expect(words).not.toMatch(/NaN|undefined|Infinity/);
        expect(windWords(t)).toContain('**April is the gustiest month**, with 30 days');
        const bare = town('2026-10-12', () => ({
            cloud_cover_avg_pct: null,
            wind_dir_dominant_deg: null,
            solar_radiation_mj_m2: null,
            snow_depth_in: null,
        }));
        expect(sunWords(bare)).toBe('');
        expect(hasSnow(bare)).toBe(false);
        expect(windWords(bare)).not.toMatch(/NaN|undefined|July/);
        const calm = town('2026-10-12', () => ({ wind_gust_max_mph: '12.0' }));
        expect(windWords(calm)).toContain('rare here in any month');
    });
});
