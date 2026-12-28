/** The sentences on Garden & Grow. ** marks the part in bold. */
import { deg, list, monthOf, MONTHS, MSTART, slotDate, slotShort, WEEKDAYS } from '../town/days';
import {
    ahead,
    byMonth,
    canSow,
    coldFor,
    CROPS,
    daysUp,
    FRUITS,
    latestSpring,
    MID,
    nextSowing,
    soaking,
    sowing,
    sowingSpans,
    tomatoHeat,
    type Crop,
    type Garden,
    type Ground,
    type Night,
    type Sowing,
    type Water,
} from './model';

const sentence = (s: string) => s.replace(/^./, (c) => c.toUpperCase());
/** "Peaches, nectarines" inside a sentence: "peaches and nectarines". */
const lower = (s: string) => (/^(European|Japanese)/.test(s) ? s : s[0].toLowerCase() + s.slice(1)).replace(', ', ' and ');
export const percent = (v: number) => `${Math.round(v * 100)}%`;
export const whole = (v: number) => v.toLocaleString('en-US');
/** Gallons as a person would say them. */
export const gallons = (v: number) => whole(v >= 1000 ? Math.round(v / 50) * 50 : v >= 100 ? Math.round(v / 5) * 5 : Math.round(v));
const yearOf = (g: Garden, half: 'spring' | 'fall', slot: number) => g.years.find((q) => q[half] === slot)?.y;

// ---- the top ----------------------------------------------------------------------------------------------------------------------------
export function topWords(g: Garden): string {
    const n = g.years.length;
    const without = g.years.filter((q) => !q.nights.length).length;
    const withSpring = g.years.filter((q) => q.spring >= 0).length;
    if (without >= n / 3) {
        const latest = latestSpring(g);

        return `Frost is rare in this record. ${without} of the ${n} years from ${g.span} had no night at risk of it${latest >= 0 ? `, and the latest in spring was ${slotDate(latest)}` : ''}.`;
    }
    if (withSpring < n - 1 && g.usualFall > 365)
        return `Frost risk was over by ${slotDate(g.safe)} in ${n - 1} of ${n} years, and most years had none in fall.`;

    return `Wait until about ${slotDate(g.safe)} to plant tomatoes, peppers and squash outside. By then frost risk was over in ${n - 1} of ${n} years. It usually comes back ${g.usualFall > 365 ? 'after the new year' : `around ${slotDate(g.usualFall)}`}.`;
}
export function weekWords(nights: Night[]): string {
    if (!nights.length) return 'The forecast is not available right now.';
    const cold = nights.filter((q) => q.lo <= 34);
    const low = nights.reduce((a, b) => (b.lo < a.lo ? b : a));
    const when = `${WEEKDAYS[new Date(`${low.date}T12:00:00Z`).getUTCDay()]} night`;
    if (!cold.length) return `**This week: no frost in the forecast.** The coldest is ${when}, ${deg(low.lo)}.`;
    const how = cold.length === nights.length ? `each of the next ${cold.length} nights` : `${cold.length} of the next ${nights.length} nights`;

    return `**This week: frost risk on ${nights.length === 1 ? 'the next night' : how}.** The coldest is ${when}, ${deg(low.lo)}. Cover tender plants or bring them in.`;
}

// ---- the date bar -----------------------------------------------------------------------------------------------------------------------
export function dateWords(g: Garden, d: number): string {
    const n = ahead(g, d);
    const of = `${n} of ${g.years.length} years`;
    const frost =
        d < MID ? (n ? `Frost risk still to come in ${of}` : 'Frost risk is over') : n ? `Frost risk has begun in ${of}` : 'No frost risk yet';

    return `${frost} · topsoil ${deg(g.soil[d])}`;
}

// ---- between the frosts -----------------------------------------------------------------------------------------------------------------
export function frostWords(g: Garden, d: number): string {
    const n = ahead(g, d);
    const y = g.years.length;
    const all = n === y ? `each of the ${y} years` : `${n} of ${y} years`;
    if (d < MID) {
        const latest = latestSpring(g);
        const last = latest >= 0 ? `The latest night was ${slotDate(latest)}, in ${yearOf(g, 'spring', latest)}.` : '';
        if (!n) return `**After ${slotDate(d)}, no spring frost risk in any of the ${y} years.** ${last}`.trim();
        const safe = n > 1 && g.safe >= 0 ? ` By ${slotDate(g.safe)} it was over in ${y - 1} of ${y}.` : '';

        return `**After ${slotDate(d)}, frost risk came again in ${all}.** ${last}${safe}`;
    }
    const first = g.early < 366 ? `The earliest was ${slotDate(g.early)}, in ${yearOf(g, 'fall', g.early)}.` : '';

    return (
        n
            ? `**By ${slotDate(d)}, the first frost risk of fall had come in ${all}.** ${first}`
            : `**By ${slotDate(d)}, no fall frost risk yet in any of the ${y} years.** ${first}`
    ).trim();
}
/** The days of a year without frost risk, between its last night in spring and its first in fall. */
export const between = (q: { y: number; spring: number; fall: number }) => q.fall - q.spring - 1 - (q.y % 4 && q.spring < 59 ? 1 : 0); // February 29 has a slot in every year
export const frostTable = (g: Garden) => ({
    heads: ['Year', 'Last in spring', 'First in fall', 'Days between', 'Nights with frost risk', 'Hard freezes'],
    rows: g.years.map((q) => [
        q.y,
        q.spring < 0 ? 'none' : slotShort(q.spring),
        q.fall > 365 ? 'none' : slotShort(q.fall),
        between(q),
        q.nights.length,
        q.nights.filter(([, hard]) => hard).length,
    ]),
});
/** Towns with no weather station near enough to hold the frost dates to (scripts/weather/frost_inland.py). */
const UNCHECKED = ['Fontana', 'Redlands', 'Rialto', 'Yucaipa'];
export const frostNote = (g: Garden) =>
    `Frost risk means a modeled low of 34° or below, ${g.span}. The model misses some of the last cold mornings in low spots, and 34° matched the freeze dates at nine weather stations better than 32° did. Even so, in about one spring in seven a station froze more than a week after the last night shown. A hard freeze is 28° or below.${UNCHECKED.includes(g.name) ? ' No station near this town has enough readings to check these dates.' : ''}`;

// ---- what to sow ------------------------------------------------------------------------------------------------------------------------
const LIGHT = CROPS.filter((c) => !c.need);
/** Crops by name, with those that take a light frost named together when each of them is there. */
function cropList(a: Crop[]): string {
    const names = a.map((c) => lower(c.name));
    if (!LIGHT.every((c) => a.includes(c))) return list(names);
    const group = `the ${LIGHT.length} crops that take a light frost`;
    const rest = a.filter((c) => c.need).map((c) => lower(c.name));

    return rest.length === 1 ? `${group}, and ${rest[0]}` : list([group, ...rest]);
}
export function sowWords(g: Garden, d: number): string {
    const on = (is: Sowing, s = d) => CROPS.filter((c) => sowing(g, c, s) === is);
    const [best, fair] = [on('best'), on('fair')];
    const them = fair.length === 1 && !fair[0].name.endsWith('s') ? 'it' : 'them';
    if (best.length)
        return `**On ${slotDate(d)} the topsoil is at its best for ${cropList(best)}.**${fair.length ? ` ${sentence(cropList(fair))} can be sown too, but this is not the best time for ${them}.` : ''}`;
    if (fair.length) return `**On ${slotDate(d)} you can sow ${cropList(fair)}, but this is not the best time for ${them}.**`;
    const soon = nextSowing(g, d);
    const next =
        soon === null ? '' : ` ${sentence(cropList(CROPS.filter((c) => canSow(sowing(g, c, soon)))))} can go in from about ${slotDate(soon)}.`;

    return `**On ${slotDate(d)}, nothing on this list is ready to sow outside.**${next}`;
}
const WAIT = { frost: 'frost', late: 'too late', cold: 'too cold', hot: 'too hot' };
/** What stands at the end of a crop's row on a date. */
export function rowWords(g: Garden, c: Crop, d: number, wide: boolean): { text: string; can: boolean } {
    const is = sowing(g, c, d);
    if (is !== 'best' && is !== 'fair') return { text: WAIT[is], can: false };
    const n = daysUp(g, c, d);
    if (n === null) return { text: 'yes', can: true };

    return { text: `${wide ? 'up in ' : ''}${Math.round(n)} ${Math.round(n) === 1 ? 'day' : 'days'}`, can: true };
}
export function tomatoWords(g: Garden): string {
    const hot = tomatoHeat(g);
    const young = 'Tomatoes and peppers are most often set out as young plants; the same frost dates apply.';
    if (!hot) return young;

    return `**Tomatoes stall in the heat.** They set fruit while days stay at 90° or below. Here the usual high is above that from ${slotDate(hot[0])} to ${slotDate(hot[1])}, so expect a gap in the crop. ${young}`;
}
export const sowTable = (g: Garden) => ({
    heads: ['Crop', 'Seed can go in outside'],
    rows: CROPS.map((c) => {
        const spans = sowingSpans(g, c).map(([a, b]) => (a === 0 && b === 365 ? 'any time' : `${slotShort(a)} to ${slotShort(b)}`));

        return [c.name, spans.join(', ') || 'not outside, going by these figures'];
    }),
});

// ---- how much water ---------------------------------------------------------------------------------------------------------------------
export function waterWords(w: Water, d: number): string {
    const year =
        w.covers < 1
            ? `Over a year rain covers ${percent(w.covers)} of what they use.`
            : 'Over a year more rain falls than they use, but most of it comes in winter.';

    return `**Around ${slotDate(d)}, ${whole(w.area)} square ${w.area === 1 ? 'foot' : 'feet'} of ${w.plant.words} use about ${gallons(w.use[d])} gallons a week.** Rain gives about ${gallons(w.rain[d])} then. ${year}`;
}
export function waterTable(w: Water) {
    const [use, rain] = [byMonth(w.use), byMonth(w.rain)];

    return { heads: ['Gallons a week', 'Plants use', 'Rain gives'], rows: MONTHS.map((m, i) => [m, gallons(use[i]), gallons(rain[i])]) };
}
export const soakDays = (v: number) => Math.max(1, Math.round(v));
export function soakWords(g: Garden, d: number): string {
    const m = monthOf(d);
    const n = soakDays(soaking(g)[m]);

    return `Days until vegetables use half the water in the top foot of the usual ground here. In ${MONTHS[m]}: **${n === 1 ? 'about a day' : `about ${n} days`}**.`;
}

// ---- fruit trees ------------------------------------------------------------------------------------------------------------------------
export function fruitWords(g: Garden): string {
    const names = (is: string[]) => FRUITS.filter((f) => is.includes(coldFor(g, f).is)).map((f) => lower(f.name));
    const [fine, less, none] = [names(['all', 'most']), names(['some']), names(['none'])];
    const lead =
        none.length === FRUITS.length
            ? 'Winters here are too mild for most fruit trees; look for low-chill kinds.'
            : fine.length === FRUITS.length
              ? 'Winters here are cold enough for each of these fruit trees.'
              : fine.length
                ? `${sentence(list(fine))} get enough cold here.`
                : 'None of these is sure of enough cold here.';

    return [
        `**${lead}**`,
        less.length && `${sentence(list(less))} fall short in some winters, so choose kinds that need less.`,
        none.length && none.length < FRUITS.length && `For ${list(none)}, look for low-chill kinds.`,
        'Fruit trees need a number of hours below 45° each winter before they flower well.',
        g.safe > MSTART[3] + 10 && fine.length && 'Late frost is the greater risk to blossom here.',
    ]
        .filter(Boolean)
        .join(' ');
}
export function coldWords(g: Garden, f: { from: number; to: number }, wide: boolean): string {
    const { is, winters } = coldFor(g, f);
    if (is === 'all') return 'enough every winter';
    if (is === 'most') return wide ? 'enough, except for the neediest kinds' : 'enough for most kinds';

    return is === 'some' ? `enough in ${winters} of ${g.winters.length} winters` : 'low-chill kinds only';
}

// ---- the ground -------------------------------------------------------------------------------------------------------------------------
export const KINDS: Array<[key: string, name: string, color: string]> = [
    ['sand', 'Sand', '#E3C48B'],
    ['sandy loam', 'Sandy loam', '#C79A5B'],
    ['loam', 'Loam', '#8F6239'],
    ['clay', 'Clay', '#5E3A24'],
];
export function groundWords(t: Ground): string {
    const main = KINDS.map(([key, name]) => ({ name: name.toLowerCase(), v: t.kinds[key] ?? 0 }))
        .filter((k) => k.v >= 0.2)
        .sort((a, b) => b.v - a.v)
        .slice(0, 2)
        .map((k) => k.name);
    const ph = t.ph >= 7.4 ? 'alkaline' : t.ph > 6.6 ? 'close to neutral' : 'mildly acid';
    const om = t.om < 1 ? ', with very little organic matter' : t.om >= 3 ? ', with a good share of organic matter' : '';

    return [
        `**Most of it is ${list(main)}, ${ph}${om}.**`,
        t.salt >= 0.15 && `${percent(t.salt)} of it is salty enough to hold many plants back.`,
        t.sodium >= 0.15 && `${percent(t.sodium)} also has too much sodium, which seals the surface.`,
        t.stop >= 0.2 && `Rock or a hard layer lies within 40 inches in ${percent(t.stop)} of it, and fruit trees want 4 feet of soil.`,
        main[0] === 'sand' && 'Sand drains fast, so water little and often.',
    ]
        .filter(Boolean)
        .join(' ');
}
