/** The sentences over the charts of Weather by Town, and the tables under them. ** marks the part in bold. The rest are in now.ts and look.ts. */
import { COMPASS, COMPASS_WORDS, GUSTS, gustsByMonth, KINDS, kindsByMonth, snowDays, sunHours, windFrom, type Season } from './charts';
import { deg, inches, known, longDate, M, mean, MONTHS, plural, quantile, runs, seasonName, type Day, type Town } from './days';

type Table = { heads: string[]; rows: Array<Array<string | number>> };
const top = (by: number[]) => by.indexOf(Math.max(...by));
const one = (by: number[]) => by.map((v) => v.toFixed(1));

/** The hottest and coldest day, for the lines under the year's figures. */
export function extremes(t: Town): string {
    const best = (a: number[], better: (x: number, y: number) => boolean): Day =>
        t.days.reduce((b, d) => (known(a[d.i]) && (!known(a[b.i]) || better(a[d.i], a[b.i])) ? d : b));
    const hot = best(t.hi, (x, y) => x > y);
    const cold = best(t.lo, (x, y) => x < y);
    const on = (d: Day) => `${MONTHS[d.m]} ${d.d}, ${d.y}`;

    return `Since ${t.firstYear} the hottest day was ${deg(t.hi[hot.i])} on ${on(hot)}, and the coldest night was ${deg(t.lo[cold.i])} on ${on(cold)}.`;
}

export function monthsWords(t: Town): string {
    const mild = kindsByMonth(t)[2];
    const best = M.map((_, m) => m).filter((m) => mild.by[m] >= 15);
    const first = best.length ? `${runs(best)} ${best.length === 1 ? 'has' : 'have'} the most mild days` : 'No month is mostly mild';
    const hot =
        t.hot.year >= 1
            ? `${MONTHS[top(t.hot.by)]} has the most days of 100° or more: ${Math.round(Math.max(...t.hot.by))}.`
            : t.hi.some((v) => v >= 100)
              ? 'Days of 100° are rare here.'
              : `No day since ${t.firstYear} reached 100°.`;

    return `**${first}**, with highs of 65 to 84°. ${Math.round(mild.year)} days a year are mild. ${hot} Select a kind of day to see it alone.`;
}
export const monthsTable = (t: Town): Table => ({
    heads: ['Days in a month', ...M],
    rows: [...kindsByMonth(t).map((k, n) => [`${KINDS[n].name}, ${KINDS[n].range}`, ...one(k.by)]), ['Freezing nights', ...one(t.cold.by)]],
});

export function rainWords(t: Town, seasons: Season[]): string {
    const share = `**The ten wettest days of a year bring about ${Math.round(t.topTen * 20) * 5}% of its rain.**`;
    // Only seasons that are over can be compared.
    const over = seasons.filter((s) => s.days.length > 360);
    if (over.length < 2) return share;
    const wet = over.reduce((a, s) => (s.total > a.total ? s : a));
    const dry = over.reduce((a, s) => (s.total < a.total ? s : a));

    return `${share} That makes seasons very different: ${dry.total.toFixed(1)} inches in ${seasonName(dry.y)} and ${wet.total.toFixed(1)} in ${seasonName(wet.y)}. An average hides this.`;
}
export function rainTable(t: Town, seasons: Season[]): Table {
    const over = seasons.filter((s) => s.days.length > 360);
    const rows = seasons.map((s) => {
        const wettest = s.days.reduce((a, d) => ((t.rain[d.i] || 0) > (t.rain[a.i] || 0) ? d : a));
        return [
            `${seasonName(s.y)}${over.includes(s) ? '' : ', so far'}`,
            s.total.toFixed(1),
            s.days.filter((d) => t.rain[d.i] >= 0.1).length,
            `${M[wettest.m]} ${wettest.d}, ${wettest.y}: ${inches(t.rain[wettest.i] || 0)} in`,
        ];
    });
    if (over.length)
        rows.push([
            'Middle season',
            quantile(
                over.map((s) => s.total),
                0.5,
            ).toFixed(1),
            '',
            '',
        ]);

    return { heads: ['Season, October to September', 'Inches', 'Days with 0.1 in or more', 'Wettest day'], rows };
}

export function windWords(t: Town): string {
    const m = top(t.gusty.by);
    const july = windFrom(t)[6];
    const known1 = t.days.filter((d) => known(t.gust[d.i]));
    const strongest = known1.reduce((a, d) => (t.gust[d.i] > t.gust[a.i] ? d : a));
    const first =
        t.gusty.by[m] >= 0.5
            ? `**${MONTHS[m]} is the gustiest month**, with ${plural(Math.round(t.gusty.by[m]), 'day', 'days')} of gusts of 40 mph or more.`
            : '**Gusts of 40 mph or more are rare here in any month.**';

    return [
        first,
        july && july.share >= 0.5 ? `In July it comes from around the ${COMPASS_WORDS[july.k]} on ${Math.round(july.share * 100)}% of days.` : '',
        `The strongest gust since ${t.firstYear} was ${Math.round(t.gust[strongest.i])} mph on ${longDate(strongest).replace(/^\w+, /, '')}.`,
    ]
        .filter(Boolean)
        .join(' ');
}
export const windTable = (t: Town): Table => ({
    heads: ['Days in a month', ...M],
    rows: [
        ...gustsByMonth(t).map((g, n) => [GUSTS[n].name, ...one(g.by)]),
        ['Mostly from', ...windFrom(t).map((f) => (f ? `${COMPASS[f.k]} ${Math.round(f.share * 100)}%` : '–'))],
    ],
});

export function sunWords(t: Town): string {
    const hours = sunHours(t);
    if (!hours) return '';
    const low = hours.indexOf(Math.min(...hours));
    const high = top(hours);
    const clear = t.clear.year ? ` About ${Math.round(t.clear.year / 5) * 5} days a year are clear or mostly clear.` : '';

    return `**Flat ground here gets the equal of ${mean(hours).toFixed(1)} hours of full-strength sun a day**, from ${hours[low].toFixed(1)} in ${MONTHS[low]} to ${hours[high].toFixed(1)} in ${MONTHS[high]}. Solar installers call these peak sun hours.${clear}`;
}

/** The winters whose snow is over: past the end of April. */
const wintersOver = (t: Town) => snowDays(t).filter((w) => w.y < t.lastYear || (w.y === t.lastYear && t.days[t.days.length - 1].m >= 4));
/** Snow has a section only where it stays: an average of five days a winter or more. */
export const hasSnow = (t: Town) => wintersOver(t).length > 0 && mean(wintersOver(t).map((w) => w.days)) >= 5;
export function snowWords(t: Town): string {
    const winters = wintersOver(t);
    const most = winters.reduce((a, w) => (w.days > a.days ? w : a));
    const least = winters.reduce((a, w) => (w.days < a.days ? w : a));

    return `**Snow lay on the ground for ${plural(most.days, 'day', 'days')} in ${seasonName(most.y)} and ${least.days} in ${seasonName(least.y)}.** Each row is a winter, and the number is the days with an inch or more. This is modeled depth.`;
}

/** What the page says about its temperatures at the foot. */
export const temperatureWords = (t: Town) =>
    `Highs and lows start from a weather model, which runs too cool by day and too warm at night here. For ${t.name}${
        t.station
            ? ' they are corrected to match the readings of a weather station in or near town.'
            : ', which has no long station record close by, they are corrected to match a finer map built from station readings around the region.'
    }`;
/** The same in a sentence, for the notes beside the charts. */
export const temperatureNote = (t: Town) =>
    t.station
        ? 'Highs and lows come from a weather model, corrected with a weather station in or near town.'
        : 'Highs and lows come from a weather model, corrected with Daymet, a map drawn from station readings.';
