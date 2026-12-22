import { describe, expect, it } from 'vitest';
import { ALL_AREAS, areasOf, browseLights, directionsUrl, isHolidayTitle, lightPins, openingChoices, pageTitle, type LightPlace } from './holiday';

const place = (name: string, over: Partial<LightPlace> = {}): LightPlace => ({
    id: name,
    name,
    kind: 'display',
    town: 'Victorville',
    area: 'Victor Valley',
    point: [34.5, -117.3],
    hours: '',
    about: '',
    notes: '',
    features: [],
    walkUp: 'No',
    cost: '',
    tickets: null,
    media: null,
    address: '',
    venue: '',
    type: '',
    organizer: '',
    setting: '',
    ages: '',
    radio: '',
    links: [],
    ...over,
});

const places = [
    place('Far', { point: [34.7, -117.3] }),
    place('Near', { walkUp: 'Yes', features: ['Music-synced lights'] }),
    place('Fair', { kind: 'event', area: 'Pahrump Valley', point: [36.2, -115.98] }),
];

const names = (list: ReturnType<typeof browseLights>) => list.map((item) => item.place.name);

describe('holiday lights', () => {
    it('opens on the Victor Valley, listed first', () => {
        expect(areasOf(places)).toEqual(['Victor Valley', 'Pahrump Valley']);
        expect(openingChoices(places).area).toBe('Victor Valley');
        expect(openingChoices([places[2]]).area).toBe(ALL_AREAS);
    });

    it('filters and puts the nearest first', () => {
        const all = { ...openingChoices(places), area: ALL_AREAS };

        expect(names(browseLights(places, all, [34.5, -117.3], null))).toEqual(['Near', 'Far', 'Fair']);
        expect(names(browseLights(places, all, [34.5, -117.3], 25))).toEqual(['Near', 'Far']);
        expect(names(browseLights(places, { ...all, kind: 'event' }, null, null))).toEqual(['Fair']);
        expect(names(browseLights(places, { ...all, walkUp: true }, null, null))).toEqual(['Near']);
        expect(names(browseLights(places, { ...all, music: true }, null, null))).toEqual(['Near']);
    });

    it('escapes what the public typed before it goes into the map', () => {
        const [pin] = lightPins([{ place: place('<img src=x onerror=1>', { hours: '<b>5</b>' }), distance: null }]);

        expect(pin.tooltip).not.toContain('<img');
        expect(pin.popup).not.toContain('<img');
        expect(pin.popup).not.toContain('<b>5');
    });

    it('asks the visitor’s map app for directions to the pin', () => {
        expect(directionsUrl([34.5, -117.3])).toBe('https://www.google.com/maps/dir/?api=1&destination=34.5,-117.3');
    });
});

describe('the page title', () => {
    it('is written from the season and recognised again for any year', () => {
        const title = pageTitle({ year: 2027, closes: 'Wednesday, December 22' });

        expect(title).toBe('2027 High Desert Holiday Light Tour Map & Events Calendar');
        expect(isHolidayTitle(title)).toBe(true);
        expect(isHolidayTitle(pageTitle({ year: 2026, closes: '' }))).toBe(true);
        expect(isHolidayTitle('Overview')).toBe(false);
        expect(isHolidayTitle('2027 Weather')).toBe(false);
    });
});
