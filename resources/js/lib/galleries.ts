import { type MuseumPicture } from '@/lib/museums';
// The Art Galleries pages: the shape of a card, and the search and filters over the cards. The records come from the
// database through App\Support\Galleries\GalleryDirectory; this file has no data of its own.

export type GalleryKind = 'gallery' | 'adjacent' | 'program';
export type GalleryVisit = 'posted' | 'check' | 'appointment';

export interface GalleryCard {
    slug: string;
    name: string;
    city: string;
    area: string;
    kind: GalleryKind;
    venue_type: string;
    /** What the place shows, as the research recorded it. */
    focus: string | null;
    /** The visitor's wording, or null until someone has written it. */
    summary: string | null;
    /** The hours as the place posted them, as free text. */
    hours: string | null;
    visit: GalleryVisit;
    visit_label: string /** The card's picture, or none: a place is listed only with a picture once the site is open. */;
    picture: MuseumPicture | null;
}

export interface GalleryDetail extends GalleryCard {
    /** The pictures of the page, the main one first. */
    pictures: MuseumPicture[];
    address: string | null;
    maps_url: string | null;
    phone: string | null;
    phone_link: string | null;
    email: string | null;
    sources: { label: string; url: string }[];
    checked_label: string | null;
    needs_check: boolean;
    elsewhere: { label: string; route: string; slug: string | null } | null;
    parent: { slug: string; name: string } | null;
    parts: { slug: string; name: string; venue_type: string }[];
}

export interface GalleryChoices {
    q: string;
    area: string;
    kind: string;
    visit: string;
    /** '1' when the visitor asked for the Inland Empire as well. */
    inland: string;
}

/** The kinds of record, in the order the page lists them, with the heading of each group. */
export const GALLERY_KINDS: { value: GalleryKind; label: string; note: string }[] = [
    { value: 'gallery', label: 'Galleries', note: '' },
    { value: 'adjacent', label: 'Studios, gardens and workshops', note: 'Places to see or make art that are not conventional galleries.' },
    { value: 'program', label: 'Art groups and programs', note: 'Groups, residencies and tours. Dates and places change, so check each one.' },
];

export const VISIT_CHOICES: { value: GalleryVisit; label: string }[] = [
    { value: 'posted', label: 'Hours posted by the gallery' },
    { value: 'check', label: 'Check before you go' },
    { value: 'appointment', label: 'By appointment' },
];

export const NO_GALLERY_CHOICES: GalleryChoices = { q: '', area: '', kind: '', visit: '', inland: '' };

/** The area the list leaves out until the visitor ticks the box for it. */
export const INLAND_AREA = 'Inland Empire';

/** The box for the Inland Empire is a wider list, not a narrower one, so it does not count. */
export const isNarrowed = (choices: GalleryChoices): boolean => Boolean(choices.q || choices.area || choices.kind || choices.visit);

/** The cards the list starts from: all of them, or all but the Inland Empire's until the box is ticked. */
export const galleryPool = (cards: GalleryCard[], choices: GalleryChoices): GalleryCard[] =>
    choices.inland ? cards : cards.filter((card) => card.area !== INLAND_AREA);

/** The choices written in an address (?area=Morongo Basin&kind=gallery), so a filtered list can be bookmarked. */
export const parseGalleryChoices = (search: string): GalleryChoices => {
    const params = new URLSearchParams(search);
    const get = (key: keyof GalleryChoices) => (params.get(key) ?? '').slice(0, 80);

    return { q: get('q'), area: get('area'), kind: get('kind'), visit: get('visit'), inland: get('inland') === '1' ? '1' : '' };
};

export const galleryQuery = (choices: GalleryChoices): string => {
    const params = new URLSearchParams();
    (Object.keys(choices) as (keyof GalleryChoices)[]).forEach((key) => {
        if (choices[key]) params.set(key, choices[key]);
    });
    const text = params.toString();

    return text ? `?${text}` : '';
};

/** The cards that match every choice made. The search looks at the name, town, kind of place and focus. */
export const browseGalleries = (cards: GalleryCard[], choices: GalleryChoices): GalleryCard[] => {
    const words = choices.q.toLowerCase().split(/\s+/).filter(Boolean);

    return galleryPool(cards, choices).filter((card) => {
        if (choices.area && card.area !== choices.area) return false;
        if (choices.kind && card.kind !== choices.kind) return false;
        if (choices.visit && card.visit !== choices.visit) return false;
        const haystack = `${card.name} ${card.city} ${card.area} ${card.venue_type} ${card.focus ?? ''} ${card.summary ?? ''}`.toLowerCase();

        return words.every((word) => haystack.includes(word));
    });
};

/** The areas in the cards, each with how many cards are in it, in alphabetical order. */
export const galleryAreas = (cards: GalleryCard[]): { value: string; count: number }[] => {
    const counts = new Map<string, number>();
    cards.forEach((card) => card.area && counts.set(card.area, (counts.get(card.area) ?? 0) + 1));

    return [...counts.entries()].map(([value, count]) => ({ value, count })).sort((a, b) => a.value.localeCompare(b.value));
};
