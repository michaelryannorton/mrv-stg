// The Museums page: the shape of a card, and the search and filters over the cards. The museums come from the database
// through App\Support\Listings\ListingDirectory; this file has no data of its own.

export interface MuseumCard {
    slug: string;
    name: string;
    community: string;
    category: string;
    topic: string;
    topic_label: string;
    summary: string;
    visit_mode: string;
    visit_label: string;
    access: 'walk_in' | 'call_ahead' | 'limited';
    notice: string | null;
    cost: string;
    hours: string | null;
}

export interface MuseumDetail extends MuseumCard {
    highlights: string | null;
    operator: string | null;
    alternate_names: string[];
    address: string | null;
    maps_url: string | null;
    phone: string | null;
    phone_link: string | null;
    email: string | null;
    admission: { who: string; price: string; note: string }[];
    visit_notes: string | null;
    extras: { label: string; text: string }[];
    needs_check: boolean;
    sources: { label: string; url: string }[];
    checked_label: string | null;
    restricted: boolean;
}

export interface MuseumChoices {
    q: string;
    community: string;
    topic: string;
    access: string;
}

export const NO_MUSEUM_CHOICES: MuseumChoices = { q: '', community: '', topic: '', access: '' };

export const ACCESS_OPTIONS: { value: MuseumCard['access']; label: string }[] = [
    { value: 'walk_in', label: 'Walk in' },
    { value: 'call_ahead', label: 'Call ahead or reserve' },
    { value: 'limited', label: 'Closed, restricted or not confirmed' },
];

/** The choices written in an address (?q=route&community=Barstow), so a filtered list can be bookmarked. */
export const parseMuseumChoices = (search: string): MuseumChoices => {
    const params = new URLSearchParams(search);
    const get = (key: keyof MuseumChoices) => (params.get(key) ?? '').slice(0, 80);

    return { q: get('q'), community: get('community'), topic: get('topic'), access: get('access') };
};

export const museumQuery = (choices: MuseumChoices): string => {
    const params = new URLSearchParams();
    (Object.keys(NO_MUSEUM_CHOICES) as (keyof MuseumChoices)[]).forEach((key) => {
        if (choices[key]) params.set(key, choices[key]);
    });
    const text = params.toString();

    return text ? `?${text}` : '';
};

/** The cards that match every choice made, in the order they came. The search looks at the name, town, kind and summary. */
export const browseMuseums = (cards: MuseumCard[], choices: MuseumChoices): MuseumCard[] => {
    const words = choices.q.toLowerCase().split(/\s+/).filter(Boolean);

    return cards.filter((card) => {
        if (choices.community && card.community !== choices.community) return false;
        if (choices.topic && card.topic !== choices.topic) return false;
        if (choices.access && card.access !== choices.access) return false;
        const haystack = `${card.name} ${card.community} ${card.category} ${card.topic_label} ${card.summary}`.toLowerCase();

        return words.every((word) => haystack.includes(word));
    });
};

/** The values of a field in the cards, each with how many cards have it, in alphabetical order. */
export const museumOptions = (cards: MuseumCard[], field: 'community' | 'topic'): { value: string; label: string; count: number }[] => {
    const counts = new Map<string, { label: string; count: number }>();
    cards.forEach((card) => {
        const value = card[field];
        if (!value) return;
        const entry = counts.get(value) ?? { label: field === 'topic' ? card.topic_label : value, count: 0 };
        entry.count += 1;
        counts.set(value, entry);
    });

    return [...counts.entries()].map(([value, { label, count }]) => ({ value, label, count })).sort((a, b) => a.label.localeCompare(b.label));
};
