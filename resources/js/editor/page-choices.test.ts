import { pageById, SITE_NAV } from '@/components/mrv/navigation';
import { describe, expect, it } from 'vitest';
import definitions from '../../content/blocks.json';

// A card or link may point only to a page that exists on the site, so no visitor is sent to a page that is not there.

describe('the pages a card may link to', () => {
    const doorway = definitions.DoorwayCard.fields.links.fields.page.options;
    const spotlight = definitions.SpotlightCard.fields.page.options;

    it('are the same for both card kinds', () => {
        expect(doorway).toEqual(spotlight);
    });

    it('are ready pages of the site navigation that have a route', () => {
        for (const id of doorway) {
            const page = pageById(SITE_NAV, id);
            expect(page?.ready, id).toBe(true);
            expect(page?.route, id).toBeTruthy();
        }
    });
});
