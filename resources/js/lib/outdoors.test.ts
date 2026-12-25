import { describe, expect, it } from 'vitest';
import { browseOutings, isNarrowed, NO_OUTING_CHOICES, outingOptions, outingQuery, parseOutingChoices, type OutingCard } from './outdoors';

const card = (over: Partial<OutingCard>): OutingCard => ({
    slug: 'a',
    name: 'A',
    locality: 'Victorville',
    region: 'Victor Valley',
    kind: 'Park',
    activities: ['Walk'],
    access: 'listed',
    access_label: 'Listed as open',
    picture: null,
    summary: null,
    length: null,
    cost: null,
    parts: 0,
    ...over,
});

const cards = [
    card({ slug: 'narrows', name: 'Mojave Narrows', activities: ['Fishing', 'Hike'] }),
    card({
        slug: 'silverwood',
        name: 'Silverwood Lake',
        region: 'Silverwood and Deep Creek',
        kind: 'Lake',
        activities: ['Boating', 'Hike'],
        access: 'check',
    }),
    card({ slug: 'snow', name: 'Snow Valley', region: 'San Bernardino Mountains', kind: 'Sports', activities: ['Tubing'], access: 'seasonal' }),
];

describe('browsing the outdoor places', () => {
    it('matches every choice made and the words of the search', () => {
        expect(browseOutings(cards, NO_OUTING_CHOICES)).toHaveLength(3);
        expect(browseOutings(cards, { ...NO_OUTING_CHOICES, activity: 'Hike' }).map((c) => c.slug)).toEqual(['narrows', 'silverwood']);
        expect(browseOutings(cards, { ...NO_OUTING_CHOICES, activity: 'Hike', access: 'check' }).map((c) => c.slug)).toEqual(['silverwood']);
        expect(browseOutings(cards, { ...NO_OUTING_CHOICES, q: 'lake boating' }).map((c) => c.slug)).toEqual(['silverwood']);
        expect(browseOutings(cards, { ...NO_OUTING_CHOICES, kind: 'Sports' }).map((c) => c.slug)).toEqual(['snow']);
    });

    it('counts the options, one place for each activity it lists', () => {
        expect(outingOptions(cards, 'activity')).toContainEqual({ value: 'Hike', count: 2 });
        expect(outingOptions(cards, 'region').map((o) => o.value)).toEqual([
            'San Bernardino Mountains',
            'Silverwood and Deep Creek',
            'Victor Valley',
        ]);
    });

    it('writes the choices in an address and reads them back, ignoring anything long', () => {
        const choices = { ...NO_OUTING_CHOICES, activity: 'Hike', region: 'Victor Valley' };
        expect(outingQuery(choices)).toBe('?region=Victor+Valley&activity=Hike');
        expect(parseOutingChoices(outingQuery(choices))).toEqual(choices);
        expect(parseOutingChoices(`?q=${'x'.repeat(200)}`).q).toHaveLength(80);
        expect(isNarrowed(NO_OUTING_CHOICES)).toBe(false);
        expect(isNarrowed(choices)).toBe(true);
    });
});
