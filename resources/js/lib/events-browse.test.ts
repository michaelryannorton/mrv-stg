import { type EventItem } from '@/types/event';
import { describe, expect, it } from 'vitest';
import { formatThrough, formatWhen } from './event-formatting';
import {
    byDay,
    cityOptions,
    cityTicked,
    countPhrase,
    dateWindow,
    eventDays,
    filterEvents,
    groupSeries,
    mapPlaces,
    miles,
    NO_CHOICES,
    openingPoints,
    parseChoices,
    parseZip,
    sortEvents,
    toggleCity,
    toQuery,
    withinRadius,
    type Choices,
} from './events-browse';
import { popupHtml } from './events-popup';

let next = 1;

function event(over: Partial<EventItem> & { city?: string | null; venueId?: number } = {}): EventItem {
    const { city = 'Hesperia', venueId = 1, ...rest } = over;
    const id = next++;
    return {
        id,
        uuid: String(id),
        title: `Event ${id}`,
        slug: String(id),
        start_at: '2026-12-02T19:00:00Z', // 11:00 Pacific, Wednesday 2 December
        end_at: null,
        timezone: 'America/Los_Angeles',
        all_day: false,
        is_free: null,
        place: city ? `Hall, ${city}` : 'Hall',
        excerpt: null,
        description: null,
        check_eligibility: false,
        link: null,
        venue: { id: venueId, name: 'Hall', city },
        organizer: null,
        categories: [],
        tags: [],
        audiences: [],
        online: false,
        point: [34.4, -117.3],
        ...rest,
    };
}

const choose = (patch: Partial<Choices>): Choices => ({ ...NO_CHOICES, ...patch });
const titles = (events: EventItem[]) => events.map((e) => e.title);

describe('the page address', () => {
    it('is empty to start and holds only what was changed', () => {
        expect(toQuery(NO_CHOICES, 'list', null)).toBe('');
        expect(toQuery(choose({ q: ' jazz ', free: true, sort: 'city' }), 'table', null)).toBe('?view=table&q=jazz&free=1&sort=city');
        expect(toQuery(choose({ when: 'today', from: '2026-12-01' }), 'week', '2026-12-07')).toBe('?view=week&date=2026-12-07&when=today');
    });

    it('reads back what it writes', () => {
        for (const choices of [
            choose({ q: 'a b', when: 'range', from: '2026-12-01', to: '2026-12-09', category: 'arts', audience: 'seniors' }),
            choose({ cities: { only: ['Apple Valley', 'Online'] }, sort: 'title', descending: true }),
            choose({ cities: { except: ['Redlands'] } }),
            choose({ cities: { only: [] } }),
        ]) {
            expect(parseChoices(toQuery(choices, 'list', null))).toEqual(choices);
        }
    });

    it('keeps several cities in one value, and ignores what it does not know', () => {
        expect(toQuery(choose({ cities: { only: ['Hesperia', 'Joshua Tree'] } }), 'list', null)).toBe('?city=Hesperia%7CJoshua+Tree');
        // As the server writes the address back.
        expect(parseChoices('?city=Hesperia%7CJoshua%20Tree').cities).toEqual({ only: ['Hesperia', 'Joshua Tree'] });
        expect(parseChoices('?when=never&sort=size&from=soon&zip=92345')).toEqual(NO_CHOICES);
    });
});

describe('cities', () => {
    const events = [
        event({ city: 'Hesperia' }),
        event({ city: 'Apple Valley' }),
        event({ city: 'Hesperia' }),
        event({ city: null }),
        event({ city: null, online: true }),
    ];

    it('lists each city once with its number, with Online and City not known last', () => {
        expect(cityOptions(events).map((o) => `${o.city} ${o.count}`)).toEqual(['Apple Valley 1', 'Hesperia 2', 'Online 1', 'City not known 1']);
    });

    it('unticks, ticks again, and works from none ticked', () => {
        const present = cityOptions(events).map((o) => o.city);
        const without = toggleCity(null, 'Hesperia', present);
        expect(cityTicked(without, 'Hesperia')).toBe(false);
        expect(cityTicked(without, 'A city that appears later')).toBe(true);
        expect(toggleCity(without, 'Hesperia', present)).toBeNull();

        const one = toggleCity({ only: [] }, 'Online', present);
        expect(titles(filterEvents(events, choose({ cities: one }), null))).toEqual([events[4].title]);
        expect(present.filter((c) => c !== 'Online').reduce((choice, c) => toggleCity(choice, c, present), one)).toBeNull();
        expect(filterEvents(events, choose({ cities: { only: [] } }), null)).toEqual([]);
    });
});

describe('dates', () => {
    it('takes calendar days in Pacific time, and an end at midnight as the day before', () => {
        expect(eventDays(event({ start_at: '2026-12-03T05:00:00Z' }))).toEqual(['2026-12-02', '2026-12-02']);
        expect(eventDays(event({ start_at: '2026-12-02T08:00:00Z', end_at: '2026-12-03T08:00:00Z' }))).toEqual(['2026-12-02', '2026-12-02']);
        expect(eventDays(event({ start_at: '2026-12-02T08:00:00Z', end_at: '2026-12-05T07:59:00Z' }))).toEqual(['2026-12-02', '2026-12-04']);
    });

    it('names the closing day only of an event that runs more than a day', () => {
        const exhibit = event({ start_at: '2026-12-02T08:00:00Z', end_at: '2026-12-05T07:59:00Z', all_day: true });
        expect(formatThrough(exhibit)).toContain('4');
        expect(formatWhen(exhibit)).toContain(' – ');
        // A show that ends after midnight, and an all-day event that ends as the next day begins, are one day.
        expect(formatThrough(event({ start_at: '2026-12-03T04:00:00Z', end_at: '2026-12-03T09:00:00Z' }))).toBeNull();
        expect(formatThrough(event({ start_at: '2026-12-02T08:00:00Z', end_at: '2026-12-03T08:00:00Z', all_day: true }))).toBeNull();
        expect(formatThrough(event())).toBeNull();
    });

    it('finds the weekend and the next seven days', () => {
        expect(dateWindow(choose({ when: 'this_weekend' }), '2026-12-02')).toEqual(['2026-12-05', '2026-12-06']);
        expect(dateWindow(choose({ when: 'this_weekend' }), '2026-12-06')).toEqual(['2026-12-05', '2026-12-06']);
        expect(dateWindow(choose({ when: 'next_7_days' }), '2026-12-28')).toEqual(['2026-12-28', '2027-01-03']);
        expect(dateWindow(choose({ when: 'range' }), '2026-12-02')).toBeNull();
    });

    it('keeps what is happening in the days chosen, and tonight means a start from five', () => {
        const running = event({ title: 'Exhibit', start_at: '2026-11-20T18:00:00Z', end_at: '2026-12-20T01:00:00Z' });
        const morning = event({ title: 'Morning' });
        const evening = event({ title: 'Evening', start_at: '2026-12-03T03:00:00Z' });
        const later = event({ title: 'Later', start_at: '2026-12-20T19:00:00Z' });
        const all = [running, morning, evening, later];

        expect(titles(filterEvents(all, choose({ when: 'today' }), '2026-12-02'))).toEqual(['Exhibit', 'Morning', 'Evening']);
        expect(titles(filterEvents(all, choose({ when: 'tonight' }), '2026-12-02'))).toEqual(['Evening']);
        expect(titles(filterEvents(all, choose({ when: 'range', from: '2026-12-10' }), '2026-12-02'))).toEqual(['Exhibit', 'Later']);
        // The calendar views choose their own dates.
        expect(filterEvents(all, choose({ when: 'tonight' }), null)).toHaveLength(4);
    });
});

describe('search and filters', () => {
    const jazz = event({
        title: 'Jazz night',
        description: 'Bring a chair to the Café.',
        categories: [{ id: 1, name: 'Music', slug: 'music' }],
        is_free: true,
    });
    const story = event({ title: 'Story time', city: 'Adelanto', audiences: [{ id: 2, name: 'Children', slug: 'children' }] });

    it('wants every word, anywhere, without regard to accents or case', () => {
        expect(titles(filterEvents([jazz, story], choose({ q: 'CAFE chair jazz' }), null))).toEqual(['Jazz night']);
        expect(titles(filterEvents([jazz, story], choose({ q: 'adelanto' }), null))).toEqual(['Story time']);
        expect(filterEvents([jazz, story], choose({ q: 'jazz adelanto' }), null)).toEqual([]);
    });

    it('filters by topic, audience and free', () => {
        expect(titles(filterEvents([jazz, story], choose({ category: 'music' }), null))).toEqual(['Jazz night']);
        expect(titles(filterEvents([jazz, story], choose({ audience: 'children' }), null))).toEqual(['Story time']);
        expect(titles(filterEvents([jazz, story], choose({ free: true }), null))).toEqual(['Jazz night']);
    });
});

describe('distance', () => {
    const origin: [number, number] = [34.36, -117.313];
    const near = event({ title: 'Near', point: [34.42, -117.3] });
    const far = event({ title: 'Far', point: [34.056, -117.195] });
    const nowhere = event({ title: 'Nowhere', point: null });

    it('measures straight-line miles', () => {
        expect(miles([34.0522, -118.2437], [36.1699, -115.1398])).toBeCloseTo(228, 0);
        expect(miles(origin, origin)).toBe(0);
    });

    it('limits by radius and counts what has no map point', () => {
        expect(titles(withinRadius([near, far, nowhere], origin, 10, false).events)).toEqual(['Near']);
        expect(withinRadius([near, far, nowhere], origin, 10, false).unplaced).toBe(1);
        expect(titles(withinRadius([near, far, nowhere], origin, 10, true).events)).toEqual(['Near', 'Nowhere']);
        expect(withinRadius([near, far, nowhere], origin, null, false).events).toHaveLength(3);
        expect(withinRadius([near, far, nowhere], null, 10, false).events).toHaveLength(3);
    });

    it('sorts by distance with the unplaced last in either direction', () => {
        expect(titles(sortEvents([nowhere, far, near], 'distance', false, origin))).toEqual(['Near', 'Far', 'Nowhere']);
        expect(titles(sortEvents([nowhere, far, near], 'distance', true, origin))).toEqual(['Far', 'Near', 'Nowhere']);
    });

    it('takes a five digit ZIP code', () => {
        expect(parseZip(' 92345 ')).toBe('92345');
        expect(parseZip('92345-1234')).toBe('92345');
        expect(parseZip('9234')).toBeNull();
        expect(parseZip('Hesperia')).toBeNull();
    });
});

describe('sort, grouping and the map', () => {
    const second = event({ title: 'Yoga', start_at: '2026-12-09T19:00:00Z', city: 'Adelanto', venueId: 2 });
    const first = event({ title: 'Yoga', city: 'Adelanto', venueId: 2 });
    const other = event({ title: 'yoga', start_at: '2026-12-02T20:00:00Z', venueId: 3 });
    const old = event({ title: 'Art show', start_at: '2026-11-01T18:00:00Z', end_at: '2026-12-31T01:00:00Z', city: null, venueId: 4 });

    it('sorts by date, city and title', () => {
        expect(sortEvents([second, other, first], 'date', false, null).map((e) => e.id)).toEqual([first.id, other.id, second.id]);
        expect(sortEvents([old, other, first], 'city', false, null).map((e) => e.id)).toEqual([first.id, other.id, old.id]);
        expect(titles(sortEvents([first, old], 'title', false, null))).toEqual(['Art show', 'Yoga']);
        // Distance with nowhere to measure from is date order.
        expect(sortEvents([second, first], 'distance', false, null)[0].id).toBe(first.id);
    });

    it('shows a repeating event once for each place, with what started earlier apart', () => {
        const series = groupSeries(sortEvents([old, second, other, first], 'date', false, null));
        expect(series.map((s) => [s.event.id, s.others.map((o) => o.id)])).toEqual([
            [old.id, []],
            [first.id, [second.id]],
            [other.id, []],
        ]);

        const { ongoing, days } = byDay(series, '2026-12-02');
        expect(ongoing.map((s) => s.event.id)).toEqual([old.id]);
        expect(days.map((d) => [d.day, d.series.length])).toEqual([['2026-12-02', 2]]);
    });

    it('puts one entry on the map for each place and keeps the rest apart', () => {
        const unplaced = event({ title: 'Online talk', online: true, point: null });
        const result = mapPlaces([first, second, other, unplaced]);

        expect(result.places.map((p) => p.events.length)).toEqual([2, 1]);
        expect(titles(result.unplaced)).toEqual(['Online talk']);
    });

    it('escapes what goes into a popup and links only web addresses', () => {
        const hostile = event({ title: '<img src=x onerror=alert(1)>', link: { url: 'javascript:alert(1)', kind: 'event' } });
        const linked = event({ title: 'Linked', venueId: 1, link: { url: 'https://example.test/a?b=1&c="2"', kind: 'event' } });
        const html = popupHtml({ ...mapPlaces([hostile, linked]).places[0], name: 'A "B" <C>' }, null);

        expect(html).not.toContain('<img');
        expect(html).not.toContain('javascript:');
        expect(html).toContain('A &quot;B&quot; &lt;C&gt;');
        expect(html).toContain('href="https://example.test/a?b=1&amp;c=&quot;2&quot;"');
    });
});

describe('countPhrase', () => {
    it('counts repeats as one event on several dates', () => {
        const a = event({ title: 'Story time' });
        const b = event({ title: 'Story time' });
        const c = event({ title: 'Book sale' });
        expect(countPhrase([a, b, c])).toBe('2 events on 3 dates');
        expect(countPhrase([a, b])).toBe('1 event on 2 dates');
        expect(countPhrase([c])).toBe('1 event');
        expect(countPhrase([])).toBe('0 events');
    });
});

describe('openingPoints', () => {
    const victorville: [number, number] = [34.52, -117.31];
    const barstow: [number, number] = [34.9, -117.02];
    const needles: [number, number] = [34.84, -114.62];
    const crestline: [number, number] = [34.24, -117.28];

    it('fits the valley and leaves farther places to zooming out', () => {
        expect(openingPoints([victorville, needles, barstow, crestline], false)).toEqual([victorville, barstow]);
    });

    it('fits all that is shown after a choice of cities or distance, or with nothing in the valley', () => {
        expect(openingPoints([victorville, needles], true)).toEqual([victorville, needles]);
        expect(openingPoints([needles, crestline], false)).toEqual([needles, crestline]);
        expect(openingPoints([], false)).toEqual([]);
    });
});
