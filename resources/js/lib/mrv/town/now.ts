/** The reading, alerts and forecast for one community (App\Support\Weather\TownNow), and the sun's times. */
import { fetchJson, MRV_API_BASE, type FetchLike } from '../api';
import { around, deg, known, mean, MONTHS, quantile, runs, slotOf, WEEKDAYS, type Town } from './days';

export interface TownNow {
    reading: { f: number; at: string; station: string; miles: number } | null;
    /** Null when the Weather Service could not be asked, which is not the same as no alerts. */
    alerts: Array<{ event: string; headline: string; ends: string | null }> | null;
    forecast: Array<{ start: string; day: boolean; f: number; rain: number; short: string; gust: number }> | null;
    /** The Weather Service's own page for the place. */
    page: string;
}
export const fetchNow = (id: number | string, fetchImpl?: FetchLike) => fetchJson<TownNow>(`${MRV_API_BASE}/now/${id}`, fetchImpl);

export interface CalendarDay {
    y: number;
    m: number;
    d: number;
    slot: number;
}
export const calendarDay = (y: number, m: number, d: number): CalendarDay => ({ y, m, d, slot: slotOf(m, d) });
/** The date in the valley at a moment, wherever the visitor is. */
export function dayAt(when: Date): CalendarDay {
    const [m, d, y] = when.toLocaleDateString('en-US', { timeZone: 'America/Los_Angeles' }).split('/').map(Number);
    return calendarDay(y, m - 1, d);
}
export const isoDay = (o: CalendarDay) => `${o.y}-${String(o.m + 1).padStart(2, '0')}-${String(o.d).padStart(2, '0')}`;
export const dayName = (o: CalendarDay) => `${MONTHS[o.m]} ${o.d}`;
export const weekday = (o: CalendarDay) => WEEKDAYS[new Date(Date.UTC(o.y, o.m, o.d)).getUTCDay()];
export const clock = (when: Date) => when.toLocaleTimeString('en-US', { timeZone: 'America/Los_Angeles', hour: 'numeric', minute: '2-digit' });

/** Sunrise and sunset, from the sun's position (NOAA's short method, good to a minute or two). */
export function sunTimes(place: { lat: number; lon: number }, o: CalendarDay): { rise: Date; set: Date } {
    const rad = Math.PI / 180;
    const n = (Date.UTC(o.y, o.m, o.d) - Date.UTC(o.y, 0, 0)) / 864e5;
    const g = ((2 * Math.PI) / 365) * (n - 0.5);
    const eq = 229.18 * (0.000075 + 0.001868 * Math.cos(g) - 0.032077 * Math.sin(g) - 0.014615 * Math.cos(2 * g) - 0.040849 * Math.sin(2 * g));
    const dec =
        0.006918 -
        0.399912 * Math.cos(g) +
        0.070257 * Math.sin(g) -
        0.006758 * Math.cos(2 * g) +
        0.000907 * Math.sin(2 * g) -
        0.002697 * Math.cos(3 * g) +
        0.00148 * Math.sin(3 * g);
    const ha = Math.acos(Math.cos(90.833 * rad) / (Math.cos(place.lat * rad) * Math.cos(dec)) - Math.tan(place.lat * rad) * Math.tan(dec)) / rad;
    const at = (h: number) => new Date(Date.UTC(o.y, o.m, o.d) + (720 - 4 * (place.lon + h) - eq) * 6e4);
    return { rise: at(ha), set: at(-ha) };
}

export interface ForecastDay extends CalendarDay {
    hi: number;
    /** Not known for today once the morning is past. */
    lo: number | null;
    rain: number;
    gust: number;
    short: string;
}
/** The forecast by date: a night belongs to the morning it ends on. Up to seven days that have a high. */
export function forecastDays(periods: TownNow['forecast']): ForecastDay[] {
    const by = new Map<string, CalendarDay & { hi?: number; lo: number | null; rain: number; gust: number; short: string }>();
    for (const p of periods ?? []) {
        const evening = !p.day && Number(p.start.slice(11, 13)) >= 12;
        const o = dayAt(new Date(Date.parse(p.start) + (evening ? 12 * 36e5 : 0)));
        const f = by.get(isoDay(o)) ?? { ...o, lo: null, rain: 0, gust: 0, short: '' };
        by.set(isoDay(o), f);
        f.rain = Math.max(f.rain, p.rain);
        f.gust = Math.max(f.gust, p.gust);
        if (p.day) [f.hi, f.short] = [p.f, p.short];
        else f.lo = p.f;
    }
    return [...by.values()].filter((f): f is ForecastDay => f.hi !== undefined).slice(0, 7);
}

/** "FW3482 Hesperia" and "BIG BEAR CITY" as a person would write them. */
export const stationName = (name: string) =>
    name
        .replace(/^[A-Z]{1,2}\d{4} /, '')
        .replace(/^[^,]+, /, '')
        .replace(/^[A-Z0-9 ]+$/, (v) => v.toLowerCase().replace(/\b[a-z]/g, (c) => c.toUpperCase()));

// ---- sentences; ** marks the part in bold ----------------------------------------------------------------------------------------
export function topWords(t: Town, today: CalendarDay, days: ForecastDay[]): string {
    const set = `The sun sets at ${clock(sunTimes(t, today).set)}.`;
    const f = days[0];
    if (!f)
        return `**Around ${dayName(today)}, ${t.name} usually reaches ${deg(t.uHi[today.slot])} by day and falls to ${deg(t.uLo[today.slot])} at night.** ${set}`;
    const above = f.hi - Math.round(t.uHi[f.slot]);
    const when = isoDay(f) === isoDay(today) ? dayName(f) : `${weekday(f)}, ${dayName(f)}`;
    const how = Math.abs(above) < 3 ? 'About a usual day' : `${Math.abs(above)}° ${above > 0 ? 'warmer' : 'cooler'} than usual`;
    return `**${how} for ${when}.** The forecast high is ${deg(f.hi)}, and ${deg(t.uHi[f.slot])} is usual. ${f.rain >= 20 ? `The chance of rain is ${f.rain}%. ` : ''}${set}`;
}

export function weekWords(t: Town, days: ForecastDay[]): string {
    const names = days.map(weekday);
    const on = (a: ForecastDay[]) =>
        runs(
            a.map((f) => days.indexOf(f)),
            names,
        );
    const o = Math.round(mean(days.map((f) => f.hi - t.uHi[f.slot])));
    const nights = days.filter((f) => f.lo !== null);
    const cold = nights.filter((f) => (f.lo as number) <= 32);
    const wet = days.filter((f) => f.rain >= 40);
    const windy = days.filter((f) => f.gust >= 40);
    const what = cold.length > 3 && days.some((f) => f.hi < 45) ? 'Rain or snow' : 'Rain';
    const wettest = days.reduce((a, f) => (f.rain > a.rain ? f : a));
    return [
        `**${Math.abs(o) < 2 ? 'Highs stay near usual this week' : `Highs average ${Math.abs(o)}° ${o > 0 ? 'above' : 'below'} usual this week`}.**`,
        !cold.length
            ? 'No freezing nights in the forecast.'
            : cold.length === nights.length
              ? 'It freezes each morning.'
              : `Freezing early on ${on(cold)}.`,
        wet.length
            ? `${what} is ${wet.length > 2 ? `possible ${on(wet)}, most likely` : 'most likely'} on ${weekday(wettest)} (${wettest.rain}%).`
            : '',
        windy.length ? `Gusts of 40 mph or more on ${on(windy)}.` : '',
    ]
        .filter(Boolean)
        .join(' ');
}

export function aroundWords(t: Town, slot: number, date: string): string {
    const his = around(t, slot).map((i) => t.hi[i]);
    return `**In the two weeks around ${date}, afternoons usually reach ${deg(t.uHi[slot])} and nights fall to ${deg(t.uLo[slot])}.** On 8 days in 10 the high is between ${deg(quantile(his, 0.1))} and ${deg(quantile(his, 0.9))}.`;
}

const inTen = (t: Town, p: number) =>
    p === 0
        ? `none since ${t.firstYear}`
        : p < 0.035
          ? 'fewer than 1 in 30'
          : p < 0.075
            ? 'about 1 in 20'
            : p > 0.95
              ? 'nearly every one'
              : `about ${Math.max(1, Math.round(p * 10))} in 10`;
/** How often each kind of day has come around a date. */
export function odds(t: Town, slot: number) {
    const near = around(t, slot);
    const share = (f: (i: number) => boolean) => near.filter(f).length / near.length;
    const hot = share((i) => t.hi[i] >= 100);
    const rows: Array<{ label: string; share: number; tone: 'cool' | 'warm' | 'wind' }> = [
        { label: 'Nights that freeze', share: share((i) => t.lo[i] <= 32), tone: 'cool' },
        ...(hot > 0 ? [{ label: 'Days that reach 100°', share: hot, tone: 'warm' as const }] : []),
        { label: 'Days with real rain, 0.1 inch or more', share: share((i) => t.rain[i] >= 0.1), tone: 'cool' },
        ...(near.some((i) => known(t.gust[i]))
            ? [{ label: 'Days with gusts of 40 mph or more', share: share((i) => t.gust[i] >= 40), tone: 'wind' as const }]
            : []),
    ];
    return rows.map((r) => ({ ...r, words: inTen(t, r.share) }));
}
