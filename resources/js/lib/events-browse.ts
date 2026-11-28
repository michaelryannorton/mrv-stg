/**
 * Search, filters, distance, sort and grouping for the public events page. Everything here runs in the visitor's browser
 * over the events the page was sent, so a ZIP code or location is never sent anywhere. Dates are Pacific calendar days.
 */
import { type EventItem } from '@/types/event';

export const ONLINE = 'Online';
export const UNKNOWN_CITY = 'City not known';

export const VIEWS = ['list', 'table', 'map', 'day', 'week', 'month'] as const;
export type ViewKey = (typeof VIEWS)[number];
export const isCalendarView = (view: ViewKey): boolean => view === 'day' || view === 'week' || view === 'month';

export const WHENS = ['any', 'today', 'tonight', 'this_weekend', 'next_7_days', 'range'] as const;
export type When = (typeof WHENS)[number];

export const SORTS = ['date', 'distance', 'city', 'title'] as const;
export type SortKey = (typeof SORTS)[number];

/** Which city boxes are ticked: all of them (null), only these, or all but these. */
export type CityChoice = null | { only: string[] } | { except: string[] };

export interface Choices {
    q: string;
    when: When;
    from: string;
    to: string;
    category: string;
    audience: string;
    free: boolean;
    cities: CityChoice;
    sort: SortKey;
    descending: boolean;
}

export const NO_CHOICES: Choices = {
    q: '',
    when: 'any',
    from: '',
    to: '',
    category: '',
    audience: '',
    free: false,
    cities: null,
    sort: 'date',
    descending: false,
};

export type Point = [number, number];

const BETWEEN_CITIES = '|';
const DATE = /^\d{4}-\d{2}-\d{2}$/;

// ---- the page address ------------------------------------------------------------------------------------------------

export function parseChoices(search: string): Choices {
    const params = new URLSearchParams(search);
    const when = params.get('when') as When;
    const sort = params.get('sort') as SortKey;
    // Several cities share one value: the server rewrites the address and keeps only the last of a repeated name.
    const cities = (name: string) => (params.get(name) ?? '').split(BETWEEN_CITIES).filter(Boolean);
    const except = cities('notcity');
    const date = (key: string) => (DATE.test(params.get(key) ?? '') ? (params.get(key) as string) : '');

    return {
        q: (params.get('q') ?? '').slice(0, 100),
        when: WHENS.includes(when) ? when : 'any',
        from: date('from'),
        to: date('to'),
        category: params.get('category') ?? '',
        audience: params.get('audience') ?? '',
        free: ['1', 'true'].includes(params.get('free') ?? ''),
        // `city=` with no value means no box is ticked.
        cities: params.has('city') ? { only: cities('city') } : except.length ? { except } : null,
        sort: SORTS.includes(sort) ? sort : 'date',
        descending: params.get('dir') === 'desc',
    };
}

/** The query string for the address bar: only what differs from the starting state. The ZIP code is never put in it. */
export function toQuery(choices: Choices, view: ViewKey, date: string | null): string {
    const params = new URLSearchParams();
    const set = (key: string, value: string) => value !== '' && params.set(key, value);

    if (view !== 'list') params.set('view', view);
    if (isCalendarView(view) && date) params.set('date', date);
    set('q', choices.q.trim());
    if (choices.when !== 'any') params.set('when', choices.when);
    if (choices.when === 'range') {
        set('from', choices.from);
        set('to', choices.to);
    }
    set('category', choices.category);
    set('audience', choices.audience);
    if (choices.free) params.set('free', '1');
    if (choices.cities && 'only' in choices.cities) {
        params.set('city', choices.cities.only.join(BETWEEN_CITIES));
    } else if (choices.cities) {
        set('notcity', choices.cities.except.join(BETWEEN_CITIES));
    }
    if (choices.sort !== 'date') params.set('sort', choices.sort);
    if (choices.descending) params.set('dir', 'desc');

    const text = params.toString();
    return text ? `?${text}` : '';
}

// ---- cities ----------------------------------------------------------------------------------------------------------

export function cityOf(event: EventItem): string {
    if (event.online) return ONLINE;
    return event.venue?.city || UNKNOWN_CITY;
}

/** The checkbox list: cities by name, then Online and City not known, each with its number of events. */
export function cityOptions(events: EventItem[]): { city: string; count: number }[] {
    const counts = new Map<string, number>();
    for (const event of events) counts.set(cityOf(event), (counts.get(cityOf(event)) ?? 0) + 1);

    const last = (city: string) => (city === UNKNOWN_CITY ? 2 : city === ONLINE ? 1 : 0);
    return [...counts].map(([city, count]) => ({ city, count })).sort((a, b) => last(a.city) - last(b.city) || a.city.localeCompare(b.city));
}

export function cityTicked(choice: CityChoice, city: string): boolean {
    if (!choice) return true;
    return 'only' in choice ? choice.only.includes(city) : !choice.except.includes(city);
}

export function toggleCity(choice: CityChoice, city: string, present: string[]): CityChoice {
    const ticked = !cityTicked(choice, city);

    if (!choice || 'except' in choice) {
        const except = ticked ? (choice?.except ?? []).filter((c) => c !== city) : [...(choice?.except ?? []), city];
        return except.length ? { except } : null;
    }

    const only = ticked ? [...choice.only, city] : choice.only.filter((c) => c !== city);
    return present.every((c) => only.includes(c)) ? null : { only };
}

// ---- dates -----------------------------------------------------------------------------------------------------------

const PACIFIC = 'America/Los_Angeles';

export function dayIn(instant: Date, timeZone: string): string {
    return instant.toLocaleDateString('en-CA', { timeZone });
}

const timeIn = (instant: Date, timeZone: string): string =>
    instant.toLocaleTimeString('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });

/** The first and last calendar day of an event. An end at exactly midnight closes the day before it. */
export function eventDays(event: Pick<EventItem, 'start_at' | 'end_at' | 'timezone'>): [string, string] {
    const zone = event.timezone || PACIFIC;
    const start = new Date(event.start_at);
    const first = dayIn(start, zone);
    if (!event.end_at) return [first, first];

    let end = new Date(event.end_at);
    if (end > start && timeIn(end, zone) === '00:00') end = new Date(end.getTime() - 1);
    const last = dayIn(end, zone);

    return [first, last < first ? first : last];
}

const addDays = (day: string, count: number): string => new Date(Date.parse(`${day}T00:00:00Z`) + count * 86_400_000).toISOString().slice(0, 10);

/** The calendar days the date choice covers, or null when any date will do. */
export function dateWindow(choices: Pick<Choices, 'when' | 'from' | 'to'>, today: string): [string, string] | null {
    switch (choices.when) {
        case 'today':
        case 'tonight':
            return [today, today];
        case 'this_weekend': {
            // Saturday and Sunday of the week that runs Monday to Sunday.
            const fromMonday = (new Date(`${today}T00:00:00Z`).getUTCDay() + 6) % 7;
            const saturday = addDays(today, 5 - fromMonday);
            return [saturday, addDays(saturday, 1)];
        }
        case 'next_7_days':
            return [today, addDays(today, 6)];
        case 'range':
            return choices.from || choices.to ? [choices.from || '0000-01-01', choices.to || '9999-12-31'] : null;
        default:
            return null;
    }
}

function matchesWhen(event: EventItem, choices: Choices, today: string): boolean {
    const window = dateWindow(choices, today);
    if (!window) return true;

    const [first, last] = eventDays(event);
    if (choices.when === 'tonight') {
        return first === today && !event.all_day && timeIn(new Date(event.start_at), event.timezone || PACIFIC) >= '17:00';
    }
    return first <= window[1] && last >= window[0];
}

// ---- search and filters ------------------------------------------------------------------------------------------------

const fold = (text: string): string => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const haystacks = new WeakMap<EventItem, string>();

function haystack(event: EventItem): string {
    let text = haystacks.get(event);
    if (text === undefined) {
        text = fold(
            [
                event.title,
                event.description ?? event.excerpt ?? '',
                event.place ?? '',
                event.venue?.city ?? '',
                event.organizer?.name ?? '',
                ...event.categories.map((c) => c.name),
                ...event.tags.map((t) => t.name),
            ].join(' '),
        );
        haystacks.set(event, text);
    }
    return text;
}

/** Every word typed must appear somewhere in the event. */
export function matchesSearch(event: EventItem, query: string): boolean {
    const words = fold(query).split(/\s+/).filter(Boolean);
    return words.every((word) => haystack(event).includes(word));
}

/**
 * The events that pass the search and filters. The date choice is left out when `today` is null: the day, week and month
 * views show their own dates.
 */
export function filterEvents(events: EventItem[], choices: Choices, today: string | null): EventItem[] {
    return events.filter(
        (event) =>
            cityTicked(choices.cities, cityOf(event)) &&
            (!choices.category || event.categories.some((c) => c.slug === choices.category)) &&
            (!choices.audience || event.audiences.some((a) => a.slug === choices.audience)) &&
            (!choices.free || event.is_free === true) &&
            matchesSearch(event, choices.q) &&
            (today === null || matchesWhen(event, choices, today)),
    );
}

// ---- distance ----------------------------------------------------------------------------------------------------------

/** Straight-line miles between two points. */
export function miles(from: Point, to: Point): number {
    const radians = (degrees: number) => (degrees * Math.PI) / 180;
    const half = (a: number, b: number) => Math.sin(radians(b - a) / 2) ** 2;
    const h = half(from[0], to[0]) + Math.cos(radians(from[0])) * Math.cos(radians(to[0])) * half(from[1], to[1]);

    return 3958.8 * 2 * Math.asin(Math.min(1, Math.sqrt(h)));
}

export function distanceOf(event: EventItem, origin: Point | null): number | null {
    return origin && event.point ? miles(origin, event.point) : null;
}

/** A five-digit ZIP code, with or without the four-digit extension; null for anything else. */
export function parseZip(input: string): string | null {
    return /^\s*(\d{5})(-\d{4})?\s*$/.exec(input)?.[1] ?? null;
}

/** Events within the radius. Those with no map point are counted apart, and kept when `keepUnplaced` is set. */
export function withinRadius(
    events: EventItem[],
    origin: Point | null,
    radius: number | null,
    keepUnplaced: boolean,
): { events: EventItem[]; unplaced: number } {
    if (!origin || !radius) return { events, unplaced: 0 };

    let unplaced = 0;
    const kept = events.filter((event) => {
        const distance = distanceOf(event, origin);
        if (distance === null) {
            unplaced++;
            return keepUnplaced;
        }
        return distance <= radius;
    });

    return { events: kept, unplaced };
}

// ---- sort and grouping ---------------------------------------------------------------------------------------------

/** Date order breaks every tie. Events with no distance or no known city come last in either direction. */
export function sortEvents(events: EventItem[], sort: SortKey, descending: boolean, origin: Point | null): EventItem[] {
    const key = sort === 'distance' && !origin ? 'date' : sort;
    const direction = descending ? -1 : 1;
    const byDate = (a: EventItem, b: EventItem) => Date.parse(a.start_at) - Date.parse(b.start_at) || a.title.localeCompare(b.title) || a.id - b.id;

    const value = (event: EventItem): string | number | null => {
        if (key === 'distance') return distanceOf(event, origin);
        if (key === 'city') return cityOf(event) === UNKNOWN_CITY ? null : cityOf(event);
        if (key === 'title') return event.title;
        return null;
    };

    return [...events].sort((a, b) => {
        if (key === 'date') return direction * byDate(a, b);

        const left = value(a);
        const right = value(b);
        if (left === null || right === null) {
            return left === right ? byDate(a, b) : left === null ? 1 : -1;
        }
        const order = typeof left === 'number' ? left - (right as number) : left.localeCompare(right as string);
        return direction * order || byDate(a, b);
    });
}

export interface Series {
    /** The first of its dates in the order given. */
    event: EventItem;
    /** The other dates of the same thing at the same place. */
    others: EventItem[];
}

const seriesKey = (event: EventItem): string =>
    `${fold(event.title).replace(/\s+/g, ' ').trim()}|${event.venue ? event.venue.id : fold(event.place ?? '')}`;

/** A repeating event once: the same title at the same place. Keeps the order the events came in. */
export function groupSeries(events: EventItem[]): Series[] {
    const groups = new Map<string, Series>();
    for (const event of events) {
        const group = groups.get(seriesKey(event));
        if (group) group.others.push(event);
        else groups.set(seriesKey(event), { event, others: [] });
    }
    return [...groups.values()];
}

/** "3 events on 9 dates" when some repeat, else "3 events". The same words in every view. */
export function countPhrase(events: EventItem[]): string {
    const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
    const listings = groupSeries(events).length;
    return listings === events.length ? plural(listings, 'event') : `${plural(listings, 'event')} on ${plural(events.length, 'date')}`;
}

/** The Mojave River Valley and its edges, from Wrightwood to Barstow and Lucerne Valley: south, north, west, east. */
const VALLEY = { south: 34.3, north: 34.95, west: -117.7, east: -116.85 };

/**
 * What the map opens on. Places far from the valley (Needles, Trona) would shrink it to a cluster, so the
 * valley's places are fitted and the rest are reached by zooming out. When the visitor has chosen cities
 * or a distance, or nothing shown is in the valley, everything shown is fitted.
 */
export function openingPoints(points: Point[], narrowed: boolean): Point[] {
    const local = points.filter(([lat, lng]) => lat >= VALLEY.south && lat <= VALLEY.north && lng >= VALLEY.west && lng <= VALLEY.east);
    return narrowed || local.length === 0 ? points : local;
}

/** For the date-ordered cards: what started before today and is still going, then the rest under each day. */
export function byDay(series: Series[], today: string): { ongoing: Series[]; days: { day: string; series: Series[] }[] } {
    const ongoing: Series[] = [];
    const days: { day: string; series: Series[] }[] = [];

    for (const item of series) {
        const [first] = eventDays(item.event);
        if (first < today) {
            ongoing.push(item);
            continue;
        }
        const group = days.find((d) => d.day === first);
        if (group) group.series.push(item);
        else days.push({ day: first, series: [item] });
    }

    return { ongoing, days };
}

// ---- the map ---------------------------------------------------------------------------------------------------------

export interface MapPlace {
    key: string;
    name: string;
    city: string | null;
    point: Point;
    events: EventItem[];
}

/** One entry per place with a map point; the rest are returned apart so the page can say how many there are. */
export function mapPlaces(events: EventItem[]): { places: MapPlace[]; unplaced: EventItem[] } {
    const places = new Map<string, MapPlace>();
    const unplaced: EventItem[] = [];

    for (const event of events) {
        if (!event.point) {
            unplaced.push(event);
            continue;
        }
        const key = event.venue ? `venue-${event.venue.id}` : event.point.join(',');
        const place = places.get(key);
        if (place) place.events.push(event);
        else
            places.set(key, {
                key,
                name: event.venue?.name ?? event.place ?? event.title,
                city: event.venue?.city ?? null,
                point: event.point,
                events: [event],
            });
    }

    return { places: [...places.values()], unplaced };
}
