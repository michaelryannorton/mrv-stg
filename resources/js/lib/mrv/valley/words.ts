/** The sentences of the Overview, and the table under its first chart. ** marks the part in bold. */
import { deg, list, MONTHS, quantile } from '../town/days';
import {
    groupAverage,
    inch,
    least,
    longDay,
    MEASURES,
    monthNumber,
    most,
    slope,
    valueOf,
    weekdayOf,
    type Choice,
    type Point,
    type Valley,
    type ValleyTown,
    type Week,
} from './model';

/** Towns with a value for the choice. */
export const pointsOf = (towns: ValleyTown[], c: Choice, week: Week | null): Point[] =>
    towns.flatMap((t) => {
        const v = valueOf(t, c, week);
        return v === null ? [] : [{ t, v }];
    });
const isToday = (week: Week, date: string) => date === week.from;

/** The top of the page: how far the day's highs reach across the valley, and the wet days ahead. */
export function openingWords(towns: ValleyTown[], week: Week | null): string {
    const climb = Math.max(...towns.map((t) => t.ft)) - Math.min(...towns.map((t) => t.ft));
    const place = `From the desert floor to Big Bear, ${towns.length} towns and ${climb > 5280 ? 'more than a mile' : `${climb.toLocaleString('en-US')} feet`} of height between them.`;
    if (!week) return place;
    const highs = pointsOf(towns, { mode: 'week', m: 'hi', date: week.days[0], month: 0 }, week);
    const [lo, hi] = [least(highs), most(highs)];
    const wet = week.days.filter((date) => {
        const p = pointsOf(towns, { mode: 'week', m: 'rain', date, month: 0 }, week);
        return p.filter((q) => q.v >= 60).length >= p.length / 2;
    });
    const later = wet.filter((d) => !isToday(week, d)).map(weekdayOf);
    const on = [later.length < wet.length && 'today', later.length > 0 && `on ${list(later)}`].filter(Boolean).join(' and ');
    const rain = wet.length ? `Rain or snow is likely in more than half the towns ${on}.` : 'No day this week looks wet across the valley.';
    const when = isToday(week, week.days[0]) ? "Today's" : `${weekdayOf(week.days[0])}'s`;

    return `${place} ${when} highs run from ${deg(lo.v)} in ${lo.t.name} to ${deg(hi.v)} in ${hi.t.name}. ${rain}`;
}

export function mapWords(points: Point[], c: Choice, week: Week | null): string {
    if (!points.length) return '';
    const m = MEASURES[c.mode][c.m];
    const [lo, hi] = [least(points), most(points)];
    const [a, b] = [m.show(lo.v), m.show(hi.v)];
    const all = points.length;
    const freeze = () => {
        const n = points.filter((p) => p.v <= 32).length;
        return !n
            ? 'No town falls to freezing.'
            : n === all
              ? 'Every town falls to freezing.'
              : `${n} of the ${all} towns ${n === 1 ? 'falls' : 'fall'} to freezing.`;
    };
    if (c.mode === 'year' || !week) {
        const month = MONTHS[c.month];
        if (c.m === 'hi') return `**A usual ${month} day reaches ${a} in ${lo.t.name} and ${b} in ${hi.t.name}.**`;
        if (c.m === 'lo') return `**A usual ${month} night falls to ${a} in ${lo.t.name} and ${b} in ${hi.t.name}.** ${freeze()}`;
        if (c.m === 'rain')
            return `**${month} brings ${a === '0' ? 'next to nothing' : `${a} inches`} to ${lo.t.name} and ${b} inches to ${hi.t.name}.** This is an average; one or two storms can bring most of it.`;
        return `**${hi.t.name} has gusts of 30 mph or more on ${b} ${b === '1' ? 'day' : 'days'} of a usual ${month}, and ${lo.t.name} on ${a}.**`;
    }
    const today = isToday(week, c.date);
    const day = weekdayOf(c.date);
    if (c.m === 'hi') {
        const off = points.flatMap(({ t, v }) => {
            const usual = week.at(t.id, c.date)?.usual;
            return usual === null || usual === undefined ? [] : [v - usual];
        });
        const far = off.length ? Math.round(quantile(off, 0.5)) : 0;
        const usual = !off.length
            ? ''
            : Math.abs(far) < 3
              ? ' That is about usual for the date.'
              : ` Most towns are around ${Math.abs(far)}° ${far > 0 ? 'warmer' : 'cooler'} than usual for the date.`;
        return `**${today ? 'Today' : day}'s highs run from ${a} in ${lo.t.name} to ${b} in ${hi.t.name}.**${usual}`;
    }
    if (c.m === 'lo') return `**${today ? 'Tonight' : `${day} night`} falls to ${a} in ${lo.t.name} and ${b} in ${hi.t.name}.** ${freeze()}`;
    if (c.m === 'rain') {
        const when = today ? 'today' : `on ${day}`;
        const n = points.filter((p) => p.v >= 60).length;
        if (hi.v < 20) return `**Little chance of rain anywhere ${when}.**`;
        const how = !n ? 'Rain or snow is possible' : `Rain or snow is likely in ${n === all ? 'every town' : `${n} of the ${all} towns`}`;
        return `**${how} ${when}.** The chance runs from ${a} in ${lo.t.name} to ${b} in ${hi.t.name}.`;
    }
    return `**${today ? 'Today' : day}'s strongest gusts reach ${b} mph in ${hi.t.name}.** The calmest forecast is ${a} mph in ${lo.t.name}.`;
}

export function heightWords(points: Point[], c: Choice): string {
    if (points.length < 3) return '';
    const line = slope(points);
    if (c.m === 'hi' || c.m === 'lo')
        return Math.abs(line.r) >= 0.65 && line.k < 0 && Math.round(-line.k) > 0
            ? `Each 1,000 feet higher is about ${Math.round(-line.k)}° cooler.`
            : 'Height explains only part of the difference here.';
    if (c.m === 'gust')
        return Math.abs(line.r) < 0.5 ? 'Height has little to do with the wind.' : `The wind is ${line.k > 0 ? 'stronger' : 'weaker'} higher up.`;
    const [desert, mountain, south] = [groupAverage(points, 'desert'), groupAverage(points, 'mountain'), groupAverage(points, 'south')];
    if (mountain <= 1.4 * desert || Number.isNaN(mountain)) return 'Height makes little difference here.';
    return south > 1.4 * desert ? 'The mountains catch the storms, and the desert behind them stays drier.' : 'The mountains get the most.';
}

/** One town's figures for the choice. */
export function townWords(t: ValleyTown, c: Choice, week: Week | null): string {
    if (c.mode === 'year') {
        const i = c.month;
        const days = Math.round(t.gust[i]);
        return `Usual ${MONTHS[i]}: high ${deg(t.hi[i])}, low ${deg(t.lo[i])}, ${inch(t.rain[i])} inches of rain, ${days} ${days === 1 ? 'day' : 'days'} with gusts of 30 mph`;
    }
    const d = week?.at(t.id, c.date);
    if (!d) return 'No forecast just now';
    const today = week !== null && isToday(week, c.date);
    const off = d.hi !== null && d.usual !== null ? d.hi - d.usual : null;
    const how = off === null ? '' : off === 0 ? ' (usual)' : ` (${Math.abs(off)}° ${off > 0 ? 'above' : 'below'} usual)`;
    const parts = [
        d.hi !== null && `high ${d.hi}°${how}`,
        d.rain !== null && `${d.rain}% chance of rain`,
        d.gust !== null && `wind to ${d.gust} mph`,
        d.night !== null && `${d.night}° ${today ? 'tonight' : 'that night'}`,
    ].filter(Boolean);

    return `${today ? 'Today' : weekdayOf(c.date)}: ${parts.join(', ')}`;
}

export function tableOf(towns: ValleyTown[], c: Choice, week: Week | null): { heads: string[]; rows: Array<Array<string | number>> } {
    const feet = (t: ValleyTown) => t.ft.toLocaleString('en-US');
    if (c.mode === 'year')
        return {
            heads: [`A usual ${MONTHS[c.month]}`, 'Feet', 'High', 'Low', 'Rain, inches', 'Days with gusts of 30 mph'],
            rows: towns.map((t) => [t.name, feet(t), deg(t.hi[c.month]), deg(t.lo[c.month]), inch(t.rain[c.month]), Math.round(t.gust[c.month])]),
        };
    const say = (v: number | null | undefined, unit = '') => (v === null || v === undefined ? '–' : `${v}${unit}`);
    return {
        heads: [longDay(c.date), 'Feet', 'High', 'Usual high', 'Chance of rain', 'Wind, mph', 'Low that night'],
        rows: towns.map((t) => {
            const d = week?.at(t.id, c.date);
            return [t.name, feet(t), say(d?.hi, '°'), say(d?.usual, '°'), say(d?.rain, '%'), say(d?.gust), say(d?.night, '°')];
        }),
    };
}

// ---- month by month -------------------------------------------------------------------------------------------------------------------
/** What five NOAA stations measured in the month that stands out: less than the model gives (scripts/weather/check_months.py in the project's root). */
const STATIONS: Record<string, string> = {
    '2026-03': ' These figures come from a weather model; five weather stations measured 11° to 13° above usual that March.',
};
export function monthsWords(months: Valley['months']): string {
    const all = Object.entries(months);
    const hot = all.reduce((a, b) => (b[1] > a[1] ? b : a));
    const cool = all.reduce((a, b) => (b[1] < a[1] ? b : a));
    const name = (key: string) => `${MONTHS[monthNumber(key)]} ${key.slice(0, 4)}`;
    const [first, second] = Math.abs(hot[1]) >= Math.abs(cool[1]) ? [hot, cool] : [cool, hot];
    const how = (v: number) => `${Math.abs(Math.round(v))}° ${v > 0 ? 'warmer' : 'cooler'}`;

    return `**${name(first[0])} was ${how(first[1])} than usual across the valley**, the furthest from usual of any month since ${all[0][0].slice(0, 4)}. ${name(second[0])} was ${how(second[1])}.${STATIONS[hot[0]] ?? ''}`;
}
export const offWords = (v: number) => {
    const r = Math.round(v);
    return r > 0 ? `+${r}` : r < 0 ? `−${-r}` : '0';
};
