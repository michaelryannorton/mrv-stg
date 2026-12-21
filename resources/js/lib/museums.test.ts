import { describe, expect, it } from 'vitest';
import { browseMuseums, museumOptions, museumQuery, NO_MUSEUM_CHOICES, parseMuseumChoices, type MuseumCard } from './museums';

const card = (over: Partial<MuseumCard>): MuseumCard => ({
    slug: 'a',
    name: 'A Museum',
    community: 'Barstow',
    category: 'Local history',
    topic: 'history',
    topic_label: 'History and heritage',
    summary: 'Things from the past.',
    visit_mode: 'walk_in',
    visit_label: 'Walk-in',
    access: 'walk_in',
    notice: null,
    cost: 'Free',
    hours: null,
    ...over,
});

const cards = [
    card({
        slug: 'a',
        name: 'Route 66 Mother Road Museum',
        community: 'Barstow',
        topic: 'transport',
        topic_label: 'Trains, roads and transportation',
    }),
    card({
        slug: 'b',
        name: 'Desert Discovery Center',
        community: 'Barstow',
        topic: 'nature',
        topic_label: 'Nature and visitor centers',
        access: 'limited',
    }),
    card({ slug: 'c', name: 'Victor Valley Museum', community: 'Apple Valley', summary: 'Fossils and geology.' }),
];

describe('browseMuseums', () => {
    it('returns every card when nothing is chosen', () => {
        expect(browseMuseums(cards, NO_MUSEUM_CHOICES)).toHaveLength(3);
    });

    it('matches every word of the search against the name, town, subject and summary', () => {
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, q: 'barstow nature' }).map((c) => c.slug)).toEqual(['b']);
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, q: 'fossils' }).map((c) => c.slug)).toEqual(['c']);
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, q: 'nothing like this' })).toEqual([]);
    });

    it('applies the town, subject and visiting choices together and keeps the order', () => {
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, community: 'Barstow' }).map((c) => c.slug)).toEqual(['a', 'b']);
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, community: 'Barstow', access: 'limited' }).map((c) => c.slug)).toEqual(['b']);
        expect(browseMuseums(cards, { ...NO_MUSEUM_CHOICES, topic: 'history' }).map((c) => c.slug)).toEqual(['c']);
    });
});

describe('the address', () => {
    it('writes only the choices made and reads them back', () => {
        expect(museumQuery(NO_MUSEUM_CHOICES)).toBe('');
        const choices = { ...NO_MUSEUM_CHOICES, q: 'route 66', community: 'Barstow' };
        expect(parseMuseumChoices(museumQuery(choices))).toEqual(choices);
    });

    it('limits what it reads from an address', () => {
        expect(parseMuseumChoices(`?q=${'x'.repeat(500)}`).q).toHaveLength(80);
    });
});

describe('museumOptions', () => {
    it('counts each town and subject and sorts them by their label', () => {
        expect(museumOptions(cards, 'community')).toEqual([
            { value: 'Apple Valley', label: 'Apple Valley', count: 1 },
            { value: 'Barstow', label: 'Barstow', count: 2 },
        ]);
        expect(museumOptions(cards, 'topic').map((o) => o.label)).toEqual([
            'History and heritage',
            'Nature and visitor centers',
            'Trains, roads and transportation',
        ]);
    });
});
