import { describe, expect, it } from 'vitest';
import { groupHelp, groupOf, helpQuery, isNarrowed, matchesNeed, needCounts, NO_HELP_CHOICES, parseHelpChoices, type HelpCard } from './find-help';

const PLACES = { victorville: 'Victorville', barstow: 'Barstow' };

const card = (over: Partial<HelpCard>): HelpCard => ({
    slug: 'a',
    name: 'A',
    scope: 'local',
    type: 'direct',
    type_label: 'Provides services',
    directory: false,
    description: 'Groceries',
    categories: ['FOOD.PANTRY'],
    areas: ['victorville'],
    phone: null,
    phone_link: null,
    hours: null,
    cost: null,
    cta: null,
    urgent: false,
    confirmed: false,
    confirmed_label: null,
    ...over,
});

const cards = [
    card({ slug: 'vv', name: 'Valley Pantry' }),
    card({ slug: 'bs', name: 'Barstow Pantry', areas: ['barstow'] }),
    card({ slug: 'co', name: 'County Benefits', scope: 'county', categories: ['FOOD.BENEFITS', 'MONEY.BENEFITS'], areas: ['county'] }),
    card({ slug: 'rg', name: 'High Desert Collaborative', areas: ['regional-unspecified'] }),
    card({ slug: 'st', name: 'CalFresh Guide', scope: 'state', categories: ['FOOD.BENEFITS'], areas: ['state'] }),
    card({ slug: 'hl', name: 'Hotline', scope: 'national', categories: ['MIND.CRISIS'], areas: ['national'], urgent: true }),
];

describe('find help choices', () => {
    it('keeps only the need and the community in the address and drops anything that is not an id', () => {
        expect(helpQuery({ need: 'FOOD.PANTRY', place: 'barstow', q: 'secret words' })).toBe('?need=FOOD.PANTRY&place=barstow');
        expect(helpQuery(NO_HELP_CHOICES)).toBe('');
        expect(parseHelpChoices('?need=FOOD&place=apple-valley&q=anything')).toEqual({ need: 'FOOD', place: 'apple-valley', q: '' });
        expect(parseHelpChoices('?need=<script>&place=../x')).toEqual(NO_HELP_CHOICES);
        expect(isNarrowed(NO_HELP_CHOICES)).toBe(false);
        expect(isNarrowed({ ...NO_HELP_CHOICES, need: 'FOOD' })).toBe(true);
    });

    it('matches a group and the kinds inside it', () => {
        expect(matchesNeed(card({ categories: ['FOOD.PANTRY'] }), 'FOOD')).toBe(true);
        expect(matchesNeed(card({ categories: ['FOOD.PANTRY'] }), 'FOOD.PANTRY')).toBe(true);
        expect(matchesNeed(card({ categories: ['FOOD.PANTRY'] }), 'FOOD.MEALS')).toBe(false);
        expect(matchesNeed(card({ categories: ['FOODIE'] }), 'FOOD')).toBe(false);
        expect(matchesNeed(card({ categories: ['MIND'] }), 'MIND')).toBe(true);
    });
});

describe('grouping the results', () => {
    it('puts a community first, then the county, the unstated region, and California and the nation', () => {
        const groups = groupHelp(cards, { need: '', place: 'barstow', q: '' }, PLACES);

        expect(groups.map((g) => [g.key, g.cards.map((c) => c.slug)])).toEqual([
            ['here', ['bs']],
            ['county', ['co']],
            ['region', ['rg']],
            ['wide', ['st', 'hl']],
        ]);
        expect(groups[0].title).toBe('In Barstow');
    });

    it('with no community chosen lists every listed community together and leaves out nothing', () => {
        const groups = groupHelp(cards, NO_HELP_CHOICES, PLACES);

        expect(groups[0].cards.map((c) => c.slug)).toEqual(['vv', 'bs']);
        expect(groups.flatMap((g) => g.cards)).toHaveLength(cards.length);
    });

    it('narrows by need and by words, and a record local to another community is left out', () => {
        expect(groupHelp(cards, { need: 'FOOD.BENEFITS', place: 'victorville', q: '' }, PLACES).flatMap((g) => g.cards.map((c) => c.slug))).toEqual([
            'co',
            'st',
        ]);
        expect(groupHelp(cards, { need: '', place: '', q: 'calfresh' }, PLACES).flatMap((g) => g.cards.map((c) => c.slug))).toEqual(['st']);
        expect(groupOf(card({ areas: ['barstow'] }), 'victorville', ['victorville', 'barstow'])).toBeNull();
    });

    it('counts a record under its group and its kind, for the community and words chosen', () => {
        const counts = needCounts(cards, { need: '', place: 'victorville', q: '' }, PLACES);

        expect(counts.get('FOOD')).toBe(4);
        expect(counts.get('FOOD.PANTRY')).toBe(2);
        expect(counts.get('FOOD.BENEFITS')).toBe(2);
        expect(counts.get('MONEY')).toBe(1);
        expect(counts.get('MIND')).toBe(1);
    });
});
