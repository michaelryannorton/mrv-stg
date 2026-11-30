import { googleCalendarUrl } from '@/lib/calendar-links';
import { type EventItem } from '@/types/event';
import { describe, expect, it } from 'vitest';

const event = (patch: Partial<EventItem> = {}): EventItem =>
    ({
        title: 'Story Time',
        start_at: '2026-12-05T18:00:00.000000Z',
        end_at: '2026-12-05T19:30:00.000000Z',
        timezone: 'America/Los_Angeles',
        all_day: false,
        description: 'Songs & books.',
        check_eligibility: false,
        link: { url: 'https://example.org/story?a=1&b=2', kind: 'event' },
        calendar_location: 'Hesperia Library, 9650 7th Ave., Hesperia, CA 92345',
        ...patch,
    }) as EventItem;

const read = (patch: Partial<EventItem> = {}) => new URL(googleCalendarUrl(event(patch)));

describe('googleCalendarUrl', () => {
    it('fills in the title, times, address and notes', () => {
        const url = read();

        expect(url.origin + url.pathname).toBe('https://calendar.google.com/calendar/render');
        expect(url.searchParams.get('action')).toBe('TEMPLATE');
        expect(url.searchParams.get('text')).toBe('Story Time');
        expect(url.searchParams.get('dates')).toBe('20261205T180000Z/20261205T193000Z');
        expect(url.searchParams.get('location')).toBe('Hesperia Library, 9650 7th Ave., Hesperia, CA 92345');
        expect(url.searchParams.get('details')).toBe('Songs & books.\n\nMore information: https://example.org/story?a=1&b=2');
    });

    it('writes an all-day event as dates ending the day after the last, in the event’s own zone', () => {
        const three = read({ all_day: true, start_at: '2026-12-01T08:00:00Z', end_at: '2026-12-04T07:59:59Z' });
        const midnight = read({ all_day: true, start_at: '2026-12-01T08:00:00Z', end_at: '2026-12-02T08:00:00Z' });
        const open = read({ all_day: true, start_at: '2026-12-31T08:00:00Z', end_at: null });

        expect(three.searchParams.get('dates')).toBe('20261201/20261204');
        expect(midnight.searchParams.get('dates')).toBe('20261201/20261202');
        expect(open.searchParams.get('dates')).toBe('20261231/20270101');
    });

    it('does not invent an end for a timed event without one', () => {
        expect(read({ end_at: null }).searchParams.get('dates')).toBe('20261205T180000Z/20261205T180000Z');
    });

    it('leaves out what there is none of', () => {
        const url = read({ calendar_location: null, description: null, link: null });

        expect(url.searchParams.has('location')).toBe(false);
        expect(url.searchParams.has('details')).toBe(false);
    });

    it('cuts a long description at a word and keeps the link and the eligibility note', () => {
        const details = read({ description: 'word '.repeat(600), check_eligibility: true }).searchParams.get('details') as string;

        expect(details.length).toBeLessThan(1150);
        expect(details).toContain('word…\n\nCheck eligibility with the organizer.\n\nMore information: https://');
    });
});
