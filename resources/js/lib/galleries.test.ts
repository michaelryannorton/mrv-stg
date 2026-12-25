import { describe, expect, it } from 'vitest';
import {
    browseGalleries,
    galleryAreas,
    galleryPool,
    galleryQuery,
    isNarrowed,
    NO_GALLERY_CHOICES,
    parseGalleryChoices,
    type GalleryCard,
} from './galleries';

const card = (over: Partial<GalleryCard>): GalleryCard => ({
    slug: 'a',
    name: 'A',
    city: 'Joshua Tree',
    area: 'Morongo Basin',
    kind: 'gallery',
    venue_type: 'Gallery',
    focus: null,
    summary: null,
    hours: null,
    visit: 'posted',
    visit_label: 'Hours posted by the gallery',
    picture: null,
    ...over,
});

const cards = [
    card({ slug: 'jt', name: 'HeyThere Projects', focus: 'Prints and editions' }),
    card({ slug: 'wr', name: 'Wrightwood Arts Center', city: 'Wrightwood', area: 'Mountains', visit: 'check', focus: 'Workshops' }),
    card({ slug: 'av', name: 'Artists of the High Desert', city: 'Hesperia', area: 'Victor Valley', kind: 'program', visit: 'appointment' }),
];

describe('browsing the galleries', () => {
    it('matches every choice made and the words of the search', () => {
        expect(browseGalleries(cards, NO_GALLERY_CHOICES)).toHaveLength(3);
        expect(browseGalleries(cards, { ...NO_GALLERY_CHOICES, area: 'Mountains' }).map((c) => c.slug)).toEqual(['wr']);
        expect(browseGalleries(cards, { ...NO_GALLERY_CHOICES, kind: 'program' }).map((c) => c.slug)).toEqual(['av']);
        expect(browseGalleries(cards, { ...NO_GALLERY_CHOICES, visit: 'check' }).map((c) => c.slug)).toEqual(['wr']);
        expect(browseGalleries(cards, { ...NO_GALLERY_CHOICES, q: 'prints joshua' }).map((c) => c.slug)).toEqual(['jt']);
    });

    it('counts the areas in alphabetical order', () => {
        expect(galleryAreas(cards)).toEqual(
            [
                { value: 'Mountains', count: 1 },
                { value: 'Morongo Basin', count: 1 },
                { value: 'Victor Valley', count: 1 },
            ].sort((a, b) => a.value.localeCompare(b.value)),
        );
    });

    it('writes the choices in an address and reads them back, ignoring anything long', () => {
        const choices = { ...NO_GALLERY_CHOICES, area: 'Morongo Basin', kind: 'gallery' };
        expect(galleryQuery(choices)).toBe('?area=Morongo+Basin&kind=gallery');
        expect(parseGalleryChoices(galleryQuery(choices))).toEqual(choices);
        expect(parseGalleryChoices(`?q=${'x'.repeat(200)}`).q).toHaveLength(80);
        expect(isNarrowed(NO_GALLERY_CHOICES)).toBe(false);
        expect(isNarrowed(choices)).toBe(true);
    });
});

describe('the Inland Empire box', () => {
    const farther = [...cards, card({ slug: 'pom', name: 'Pomona Gallery', city: 'Pomona', area: 'Inland Empire' })];

    it('leaves the Inland Empire out until the box is ticked, then adds it', () => {
        expect(browseGalleries(farther, NO_GALLERY_CHOICES).map((c) => c.slug)).toEqual(['jt', 'wr', 'av']);
        expect(browseGalleries(farther, { ...NO_GALLERY_CHOICES, inland: '1' })).toHaveLength(4);
        expect(browseGalleries(farther, { ...NO_GALLERY_CHOICES, area: 'Inland Empire' })).toHaveLength(0);
        expect(browseGalleries(farther, { ...NO_GALLERY_CHOICES, area: 'Inland Empire', inland: '1' }).map((c) => c.slug)).toEqual(['pom']);
        expect(galleryAreas(galleryPool(farther, NO_GALLERY_CHOICES)).map((a) => a.value)).not.toContain('Inland Empire');
    });

    it('is kept in the address and does not count as narrowing the list', () => {
        const ticked = { ...NO_GALLERY_CHOICES, inland: '1' };
        expect(galleryQuery(ticked)).toBe('?inland=1');
        expect(parseGalleryChoices('?inland=1').inland).toBe('1');
        expect(parseGalleryChoices('?inland=yes').inland).toBe('');
        expect(isNarrowed(ticked)).toBe(false);
    });
});
