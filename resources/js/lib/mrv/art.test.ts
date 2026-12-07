import { describe, expect, it } from 'vitest';
import { artPins, artQuery, browseArt, initials, milesText, NO_ART_CHOICES, optionsOf, parseArtChoices, type ArtCard } from './art';

const card = (code: string, more: Partial<ArtCard> = {}): ArtCard => ({
    code,
    title: code,
    type: 'Mural',
    town: 'Victorville',
    venue: 'A wall',
    year: '',
    status: 'current',
    statusLabel: '',
    point: [34.5, -117.3],
    precision: 'address',
    route66: false,
    credit: '',
    artists: [],
    picture: null,
    pictureCount: 0,
    text: code,
    ...more,
});

const cards = [
    card('Far', { point: [34.9, -117.02], town: 'Barstow', year: '2001', route66: true, text: 'Far Barstow mural by Ramón' }),
    card('Near', { point: [34.5, -117.31], year: '2019' }),
    card('Gone', { status: 'removed', type: 'Sculpture' }),
    card('Nowhere', { point: null, precision: null }),
];

const codes = (found: { card: ArtCard }[]) => found.map((f) => f.card.code);
const here: [number, number] = [34.5, -117.3];

describe('public art browsing', () => {
    it('sorts by distance, with places of unknown position last', () => {
        expect(codes(browseArt(cards, NO_ART_CHOICES, here, null))).toEqual(['Gone', 'Near', 'Far', 'Nowhere']);
    });

    it('sorts by title when there is no place to measure from, and by newest', () => {
        expect(codes(browseArt(cards, NO_ART_CHOICES, null, null))).toEqual(['Far', 'Gone', 'Near', 'Nowhere']);
        expect(codes(browseArt(cards, { ...NO_ART_CHOICES, sort: 'newest' }, here, null))).toEqual(['Near', 'Far', 'Gone', 'Nowhere']);
    });

    it('keeps only what is within the distance, once there is a place to measure from', () => {
        expect(codes(browseArt(cards, NO_ART_CHOICES, here, 5))).toEqual(['Gone', 'Near']);
        expect(browseArt(cards, NO_ART_CHOICES, null, 5)).toHaveLength(4);
    });

    it('filters by words without regard to accents, town, type, Route 66 and standing', () => {
        const found = (more: object) => codes(browseArt(cards, { ...NO_ART_CHOICES, ...more }, null, null));
        expect(found({ q: 'ramon barstow' })).toEqual(['Far']);
        expect(found({ town: 'Barstow' })).toEqual(['Far']);
        expect(found({ type: 'Sculpture' })).toEqual(['Gone']);
        expect(found({ route66: true })).toEqual(['Far']);
        expect(found({ standing: true })).toEqual(['Far', 'Near', 'Nowhere']);
    });

    it('keeps the choices in the address and nothing about where the visitor is', () => {
        const choices = { ...NO_ART_CHOICES, view: 'map' as const, q: 'train', town: 'Barstow', route66: true };
        expect(artQuery(choices)).toBe('?view=map&q=train&town=Barstow&route66=1');
        expect(parseArtChoices(artQuery(choices))).toEqual(choices);
        expect(artQuery(NO_ART_CHOICES)).toBe('');
        expect(parseArtChoices('?view=nonsense&sort=nonsense')).toEqual(NO_ART_CHOICES);
    });

    it('lists the towns present with their numbers', () => {
        expect(optionsOf(cards, 'town')).toEqual([
            { value: 'Barstow', count: 1 },
            { value: 'Victorville', count: 3 },
        ]);
    });

    it('does not let a work known only to its ZIP code head the list', () => {
        const found = browseArt([card('Zip', { precision: 'approximate' }), card('Near', { point: [34.5, -117.31] })], NO_ART_CHOICES, here, null);
        expect(codes(found)).toEqual(['Near', 'Zip']);
    });

    it('says "about" for a distance known only to the ZIP code', () => {
        expect(milesText(3.24, 'address')).toBe('3.2 mi');
        expect(milesText(31.6, 'recorded')).toBe('32 mi');
        expect(milesText(3.24, 'approximate')).toBe('distance not exact');
        expect(milesText(12.4, 'approximate')).toBe('about 12 mi');
        expect(milesText(null, null)).toBe('');
    });

    it('pins one marker for each spot, escaped, and none for a ZIP code centre', () => {
        const pins = artPins(
            [
                card('A', { title: 'A <b>' }),
                card('B'),
                card('C', { point: [34.6, -117.4] }),
                card('D', { precision: 'approximate' }),
                card('E', { point: null }),
            ],
            (code) => `/public-art/${code}`,
        );
        expect(pins).toHaveLength(2);
        expect(pins[0].tooltip).toBe('2 works: A wall');
        expect(pins[0].popup).toContain('<a href="/public-art/A">A &lt;b&gt;</a>');
    });

    it('makes initials from a name', () => {
        expect(initials('Vanessa M. Gomez')).toBe('VM');
        expect(initials('Weiming Chen')).toBe('WC');
        expect(initials('kcdc')).toBe('K');
    });
});
