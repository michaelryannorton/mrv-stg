import { type MuseumPicture } from '@/lib/museums';
// The Outdoors pages: the shape of a card, and the search and filters over the cards. The records come from the database
// through App\Support\Outdoors\OutingDirectory; this file has no data of its own.

export interface OutingCard {
    slug: string;
    name: string;
    locality: string;
    region: string;
    kind: string;
    activities: string[];
    access: 'listed' | 'check' | 'seasonal' | 'scheduled' | 'permit';
    access_label: string;
    /** The visitor's wording, or null while only the research note exists. */
    summary: string | null;
    length: string | null;
    cost: string | null;
    /** How many records sit inside this one (trails in a park). */
    parts: number /** The card's picture, or none: a place is listed only with a picture once the site is open. */;
    picture: MuseumPicture | null;
}

export interface OutingPart {
    slug: string;
    name: string;
    kind: string;
    length: string | null;
    access_label: string;
}

export interface OutingDetail extends OutingCard {
    /** The pictures of the page, the main one first. */
    pictures: MuseumPicture[];
    research_note: string | null;
    access_note: string | null;
    how_to_participate: string | null;
    access_detail: string | null;
    location_hint: string | null;
    maps_url: string | null;
    effort: string | null;
    gain_ft: number | null;
    needs_check: boolean;
    sources: { label: string; url: string }[];
    checked_label: string | null;
    parent: { slug: string; name: string } | null;
    children: OutingPart[];
    related: OutingPart[];
}

export interface OutingChoices {
    q: string;
    region: string;
    activity: string;
    kind: string;
    access: string;
}

export const NO_OUTING_CHOICES: OutingChoices = { q: '', region: '', activity: '', kind: '', access: '' };

export const isNarrowed = (choices: OutingChoices): boolean => Object.values(choices).some(Boolean);

/** The choices written in an address (?activity=Hike&region=Victor Valley), so a filtered list can be bookmarked. */
export const parseOutingChoices = (search: string): OutingChoices => {
    const params = new URLSearchParams(search);
    const get = (key: keyof OutingChoices) => (params.get(key) ?? '').slice(0, 80);

    return { q: get('q'), region: get('region'), activity: get('activity'), kind: get('kind'), access: get('access') };
};

export const outingQuery = (choices: OutingChoices): string => {
    const params = new URLSearchParams();
    (Object.keys(choices) as (keyof OutingChoices)[]).forEach((key) => {
        if (choices[key]) params.set(key, choices[key]);
    });
    const text = params.toString();

    return text ? `?${text}` : '';
};

/** The cards that match every choice made. The search looks at the name, place, kind and activities. */
export const browseOutings = (cards: OutingCard[], choices: OutingChoices): OutingCard[] => {
    const words = choices.q.toLowerCase().split(/\s+/).filter(Boolean);

    return cards.filter((card) => {
        if (choices.region && card.region !== choices.region) return false;
        if (choices.kind && card.kind !== choices.kind) return false;
        if (choices.access && card.access !== choices.access) return false;
        if (choices.activity && !card.activities.includes(choices.activity)) return false;
        const haystack = `${card.name} ${card.locality} ${card.region} ${card.kind} ${card.activities.join(' ')} ${card.summary ?? ''}`.toLowerCase();

        return words.every((word) => haystack.includes(word));
    });
};

/** The values of a field in the cards (or of the activities), each with how many cards have it, in alphabetical order. */
export const outingOptions = (cards: OutingCard[], field: 'region' | 'kind' | 'activity'): { value: string; count: number }[] => {
    const counts = new Map<string, number>();
    cards.forEach((card) => {
        const values = field === 'activity' ? card.activities : [card[field]];
        values.filter(Boolean).forEach((value) => counts.set(value, (counts.get(value) ?? 0) + 1));
    });

    return [...counts.entries()].map(([value, count]) => ({ value, count })).sort((a, b) => a.value.localeCompare(b.value));
};

export const ACCESS_CHOICES: { value: OutingCard['access']; label: string }[] = [
    { value: 'listed', label: 'Listed as open' },
    { value: 'check', label: 'Confirm before you go' },
    { value: 'seasonal', label: 'Seasonal' },
    { value: 'scheduled', label: 'Set dates or sign-up' },
    { value: 'permit', label: 'Permit needed' },
];
