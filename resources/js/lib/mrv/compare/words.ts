/** The sentences on Compare Towns; ** marks the part in bold. */
import { deg, known, list, mean, monthOf, MONTHS, MSTART, slotDate, type Town } from '../town/days';
import { inch, weekdayOf, type Week } from '../valley/model';
import {
    gapsOf,
    narrowest,
    SCALES,
    spanDays,
    tally,
    warmAs,
    widest,
    yearValues,
    type Apart,
    type Placed,
    type Side,
    type Window,
    type YearMeasure,
} from './model';

const days = (n: number) => `${Math.round(n)} ${Math.round(n) === 1 ? 'day' : 'days'}`;
const side = (v: number) => (v < 0 ? 'cooler' : 'warmer');
const apart = (a: Placed, b: Placed, k: 'hi' | 'lo') => mean(b[k].map((v, i) => v - a[k][i]));

/** "mid-May" */
export function about(slot: number): string {
    const s = (((Math.round(slot) % 366) + 366) % 366) as number;
    const m = monthOf(s);
    const d = s - MSTART[m] + 1;

    return d <= 10 ? `early ${MONTHS[m]}` : d <= 20 ? `mid-${MONTHS[m]}` : `late ${MONTHS[m]}`;
}

// ---- the top --------------------------------------------------------------------------------------------------------------------
const WINDS = ['east', 'northeast', 'north', 'northwest', 'west', 'southwest', 'south', 'southeast'];
/** Miles, and the way, from one town to another. */
export function between(a: Pick<Placed, 'lat' | 'lon'>, b: Pick<Placed, 'lat' | 'lon'>): [number, string] {
    const r = Math.PI / 180;
    const x = (b.lon - a.lon) * r * Math.cos(((a.lat + b.lat) / 2) * r);
    const y = (b.lat - a.lat) * r;

    return [3959 * Math.hypot(x, y), WINDS[Math.round((Math.atan2(y, x) / Math.PI) * 4 + 8) % 8]];
}
const TIMES = ['', '', 'twice', 'three times', 'four times', 'five times', 'six times'];
export function rainWords(a: number, b: number): string {
    const r = b / a;
    const n = Math.round(r);
    if (r > 0.88 && r < 1.14) return 'about as much rain and snow';
    if (r >= 1.8) return `${Math.abs(r - n) < 0.2 ? '' : r < n ? 'almost ' : 'more than '}${TIMES[n] ?? `${n} times`} the rain and snow`;
    const share = Math.round(Math.abs(r - 1) * 20) * 5;

    return `${share}% ${r > 1 ? 'more' : 'less'} rain and snow`;
}
export function topWords(who: Placed[]): string {
    const [a, b] = who;
    if (who.length > 2) {
        const by = [...who].sort((p, q) => mean(q.hi) - mean(p.hi));
        const rain = [...who].sort((p, q) => q.inches - p.inches);
        const [warm, cool, wet, dry] = [by[0], by[by.length - 1], rain[0], rain[rain.length - 1]];
        const gap = Math.round(apart(cool, warm, 'hi'));
        const highs =
            gap < 1
                ? 'Their days are equally warm on average.'
                : `${warm.name} has the warmest days and ${cool.name} the coolest, ${gap}° apart on average.`;

        return `${highs} ${wet.name} gets the most rain and snow, ${wet.inches.toFixed(0)} inches a year, and ${dry.name} the least, ${dry.inches.toFixed(0)}.`;
    }
    const [miles, way] = between(a, b);
    const ft = b.ft - a.ft;
    const level = Math.abs(ft) < 100;
    const place = `${b.name} is ${Math.round(miles)} miles ${way} of ${a.name}${level ? ', at about the same height' : ` and ${Math.abs(ft).toLocaleString('en-US')} feet ${ft > 0 ? 'higher' : 'lower'}`}.`;
    const rain = rainWords(a.inches, b.inches);
    const [h, l] = [apart(a, b, 'hi'), apart(a, b, 'lo')];
    if (Math.abs(h) < 1.5 && Math.abs(l) < 1.5)
        return `${place} Through the year the two are within about a degree of each other${rain.startsWith('about') ? ', and they get about as much rain and snow' : `, but ${b.name} gets ${rain}`}.`;
    const say = (v: number) => (Math.abs(v) < 1 ? 'much the same' : `about ${Math.abs(Math.round(v))}° ${side(v)}`);

    return `${place} On average its days are ${say(h)} and its nights ${say(l)}, and it gets ${rain}.`;
}

// ---- in an average year ---------------------------------------------------------------------------------------------------------
export function scaleWords(who: Placed[], all: Placed[] | Array<Omit<Placed, 'slot' | 'ink'>>): string {
    const line = `Each line runs from the lowest of the ${all.length} towns to the highest. The pale marks are the other towns.`;
    if (who.length > 2) return line;
    const [a, b] = who;
    const big = SCALES.flatMap((s) => {
        if (!s.more) return [];
        const d = Math.round(s.get(b)) - Math.round(s.get(a));
        const size = Math.abs(d) / Math.max(1, ...all.map(s.get));
        return size > 0.05 ? [{ more: s.more, d, size }] : [];
    })
        .sort((p, q) => q.size - p.size)
        .slice(0, 2);
    if (!big.length) return `**Hot days, freezing nights and wind come to nearly the same.** ${line}`;
    const more = ({ more, d }: (typeof big)[number]) => `${Math.abs(d)} ${more[Math.abs(d) === 1 ? 0 : 1]}`;
    const who1 = (d: number) => (d > 0 ? b.name : a.name);
    const [p, q] = big;
    const second = !q ? '' : p.d > 0 === q.d > 0 ? ` and ${more(q)}` : `, and ${who1(q.d)} has ${more(q)}`;

    return `**${who1(p.d)} has ${more(p)}${second}.** ${line}`;
}

// ---- through the year -------------------------------------------------------------------------------------------------------------
export const YEAR_MEASURES: Array<[YearMeasure, string]> = [
    ['high', 'Highs'],
    ['low', 'Lows'],
    ['rain', 'Rain'],
    ['windy', 'Windy days'],
];
export const byDate = (m: YearMeasure) => m === 'high' || m === 'low';
export const showYear = (m: YearMeasure) => (byDate(m) ? deg : m === 'rain' ? inch : (v: number) => String(Math.round(v)));
export function throughWords(sides: Side[], m: YearMeasure): string {
    const values = sides.map((s) => yearValues(s.town, m));
    const show = showYear(m);
    if (byDate(m)) {
        const gaps = gapsOf(values);
        const [big, small] = [widest(gaps), narrowest(gaps)];
        const what = m === 'high' ? 'days' : 'nights';
        if (big.d < 2) return `**Usual ${what} are within ${Math.max(1, Math.ceil(big.d))}° of each other all year.**`;
        const best = sides.length === 2 ? [0, 1].map((k) => gaps.filter((g) => g.up === k && g.d > 1.5)) : [];
        if (best.length && best.every((g) => g.length)) {
            const [p, q] = best.map(widest).sort((x, y) => y.d - x.d);
            return `**They trade places.** ${sides[p.up].name} has the warmer ${what} by ${Math.round(p.d)}° in ${about(p.i)}, and ${sides[q.up].name} by ${Math.round(q.d)}° in ${about(q.i)}.`;
        }
        const least = Math.round(small.d);
        return `**The gap is widest in ${about(big.i)}, when ${sides[big.up].name} ${what} are usually ${Math.round(big.d)}° warmer than in ${sides[big.down].name}.** ${least ? `It is narrowest in ${about(small.i)}, at ${least}°.` : `In ${about(small.i)} there is almost none.`}`;
    }
    const unit = (v: number) => (m === 'rain' ? 'inches' : Math.round(v) === 1 ? 'day' : 'days');
    const top = values.map((v) => v.indexOf(Math.max(...v)));
    const kind = m === 'rain' ? 'wettest' : 'windiest';
    const both = sides.length === 2 ? 'both' : 'each of them';
    /** "26 days", and only the number for the towns after the first. */
    const most = (k: number) => `${show(values[k][top[k]])}${k ? '' : ` ${unit(values[k][top[k]])}`}`;
    const peaks = top.every((i) => i === top[0])
        ? `The ${kind} month is ${MONTHS[top[0]]} in ${both}: ${list(sides.map((s, k) => `${most(k)} in ${s.name}`))}.`
        : `The ${kind} month is ${list(sides.map((s, k) => `${MONTHS[top[k]]} in ${s.name} (${most(k)})`))}.`;
    if (m === 'windy') return `**${peaks}** A windy day has a gust of 30 mph or more.`;
    const summer = sides
        .map((s, k) => ({ name: s.name, share: (values[k][6] + values[k][7] + values[k][8]) / (values[k].reduce((x, y) => x + y, 0) || 1) }))
        .reduce((x, y) => (y.share > x.share ? y : x));

    return `**${peaks}** ${summer.share > 0.12 ? `Summer storms bring ${summer.name} ${Math.round(summer.share * 100)}% of its rain from July to September. ` : ''}These are averages; one or two storms can bring most of a month.`;
}

// ---- when one is as warm as the other -----------------------------------------------------------------------------------------------
const stretch = ([a, b]: [number, number]) =>
    b - a > 24 ? { long: true, text: `from ${about(a)} to ${about(b)}` } : { long: false, text: about((a + b) / 2) };
export function alikeWords(sides: Side[], from: number, slot: number): string {
    const me = sides[from];
    const v = me.town.uHi[slot];
    const others = sides
        .filter((s) => s !== me)
        .map((s) => {
            const u = s.town.uHi;
            const when = warmAs(u, v);
            if (when.length) {
                if (when[0][1] - when[0][0] >= 365) return `${s.name} is about that warm all year.`;
                const parts = when.map(stretch);
                const text = parts.some((p) => p.long)
                    ? list(parts.map((p) => (p.long ? p.text : `in ${p.text}`)))
                    : `in ${list(parts.map((p) => p.text))}`;
                return `${s.name} is that warm ${text}.`;
            }
            const [top, low] = [Math.max(...u), Math.min(...u)];
            return v > top
                ? `${s.name} never is; its warmest usual high is ${deg(top)}, in ${about(u.indexOf(top))}.`
                : `${s.name} never is that cool; its coolest usual high is ${deg(low)}, in ${about(u.indexOf(low))}.`;
        });

    return `**The usual high in ${me.name} on ${slotDate(slot)} is ${deg(v)}.** ${others.join(' ')}`;
}

// ---- this week ------------------------------------------------------------------------------------------------------------------------
export const LIKELY = 50;
/** The dates for which every town has a high. */
export const sharedDates = (who: Placed[], week: Week) => week.days.filter((d) => who.every((t) => week.at(t.id, d)?.hi != null));
export function weekWords(who: Placed[], week: Week): string {
    const dates = sharedDates(who, week);
    if (!dates.length) return '';
    const at = (t: Placed, d: string) => week.at(t.id, d);
    const name = (d: string) => (d === week.from ? 'today' : weekdayOf(d));
    /** "today, Wednesday and Friday", "on Wednesday and Friday" */
    const on = (a: string[]) => `${a[0] === week.from ? '' : 'on '}${list(a.map(name))}`;
    const gaps = dates.map((d) => {
        const by = [...who].sort((p, q) => (at(q, d)?.hi as number) - (at(p, d)?.hi as number));
        const [up, down] = [by[0], by[by.length - 1]];
        return { d, up, down, gap: (at(up, d)?.hi as number) - (at(down, d)?.hi as number) };
    });
    const big = gaps.reduce((a, b) => (b.gap > a.gap ? b : a));
    const first =
        big.gap < 3
            ? 'Highs stay within a few degrees of each other this week.'
            : `The widest gap in highs is ${big.gap}°, ${on([big.d])}: ${at(big.up, big.d)?.hi}° in ${big.up.name} and ${at(big.down, big.d)?.hi}° in ${big.down.name}.`;

    const likely = (d: string) => who.filter((t) => (at(t, d)?.rain ?? 0) >= LIKELY);
    const all = dates.filter((d) => likely(d).length === who.length);
    const some = new Map<string, string[]>();
    for (const d of dates) {
        const where = likely(d);
        if (!where.length || where.length === who.length) continue;
        const key = list(where.map((t) => t.name));
        some.set(key, [...(some.get(key) ?? []), d]);
    }
    const only = [...some].slice(0, 2).map(([where, a]) => {
        const when = on(a);
        return ` ${when[0].toUpperCase()}${when.slice(1)}${a.length > 1 ? ',' : ''} it is likely only in ${where}.`;
    });
    const rain = all.length
        ? ` Rain or snow is likely in ${who.length === 2 ? 'both' : 'each of them'} ${on(all)}.`
        : some.size
          ? ''
          : ` Rain is not likely in ${who.length === 2 ? 'either' : 'any'} of them.`;
    const text = only.map((s, k) => (!all.length && k === 0 ? s.replace('it is likely', 'rain or snow is likely') : s)).join('');

    return `**${first}**${rain}${text}`;
}

// ---- how often ------------------------------------------------------------------------------------------------------------------------
export function oftenWords(a: string, b: string, x: Apart): string {
    if (Math.abs(x.middle) < 1) {
        const [name, n] = x.second >= x.first ? [b, x.second] : [a, x.first];
        return `**Neither has the warmer days as a rule.** ${name} is the warmer of the two on about ${days(n)} a year.`;
    }
    const other = x.middle < 0 ? x.second : x.first;
    const how = other < 5 ? 'nearly every day' : other < 40 ? 'most days' : 'more days than not';

    return `**${b} is ${side(x.middle)} than ${a} on ${how}.**${other < 0.5 ? '' : ` It is the other way around on about ${days(other)} a year.`}`;
}
export function rangeWords(b: string, x: Apart): string {
    const [lo, hi] = [Math.round(x.low), Math.round(x.high)];
    if (lo < 0 && hi > 0) return `On 8 of 10 days ${b} is between ${-lo}° cooler and ${hi}° warmer.`;
    const [p, q] = [Math.min(Math.abs(lo), Math.abs(hi)), Math.max(Math.abs(lo), Math.abs(hi))];

    if (!q) return 'On 8 of 10 days they are within a degree of each other.';

    return `On 8 of 10 days ${b} is ${p === q ? `about ${q}°` : p ? `${p}° to ${q}°` : `up to ${q}°`} ${side(x.middle)}.`;
}
export function wetWords(a: string, b: string, [only, both, other]: Apart['wet']): string {
    const base = 'Days in an average year with a tenth of an inch or more.';
    const [more, less, n] = only >= other ? [a, b, only + both] : [b, a, other + both];

    return n ? `${base} Of the wet days in ${more}, ${less} is wet on ${Math.round((100 * both) / n)}%.` : base;
}

// ---- look back ------------------------------------------------------------------------------------------------------------------------
export const dayWords = (t: Town, i: number) => {
    const d = t.days[i];

    return `${MONTHS[d.m]} ${d.d}, ${d.y}`;
};
export function backWords(sides: Side[], w: Window, m: 'high' | 'low'): string {
    const key = m === 'high' ? 'hi' : 'lo';
    const what = m === 'high' ? 'days' : 'nights';
    const t = sides[0].town;
    const span = `**${dayWords(t, w.at)} to ${dayWords(t, w.at + w.len - 1)}.**`;
    const by = sides.map((s) => ({ s, v: tally(s.town, w)[key] })).sort((p, q) => q.v - p.v);
    const [warm, cool] = [by[0], by[by.length - 1]];
    const both = spanDays(w).filter((i) => known(warm.s.town[key][i]) && known(cool.s.town[key][i]));
    if (!both.length) return span;
    const n = both.filter((i) => warm.s.town[key][i] > cool.s.town[key][i]).length;
    const gap = warm.v - cool.v;

    return `${span} ${warm.s.name} had warmer ${what} than ${cool.s.name} on ${n === both.length ? `each of the ${n} dates` : `${n} of ${both.length} dates`}, by ${gap < 1 ? 'less than a degree' : deg(gap)} on average.`;
}
