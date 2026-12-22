// The Find Help pages: the shape of a card, and the need, community and search choices over the cards. The records come
// from the database through App\Support\FindHelp\HelpDirectory; this file has no data of its own.

export interface HelpCard {
    slug: string;
    name: string;
    scope: string;
    type: string;
    type_label: string;
    /** True when the outside link is a list of providers, not the provider. */
    directory: boolean;
    description: string;
    /** Category ids of the kinds of help that fit (FOOD.PANTRY). */
    categories: string[];
    /** Service area ids: a community (victorville), county, state, national or regional-unspecified. */
    areas: string[];
    phone: string | null;
    phone_link: string | null;
    hours: string | null;
    cost: string | null;
    cta: string | null;
    urgent: boolean;
    confirmed: boolean;
    confirmed_label: string | null;
}

export interface HelpDetail extends HelpCard {
    intake: string | null;
    eligibility: string | null;
    languages: string | null;
    audience: string[];
    address: string | null;
    email: string | null;
    areas_label: string;
    categories_labels: { id: string; label: string }[];
    sources: { label: string; url: string }[];
    checked_label: string | null;
}

export interface HelpNeed {
    id: string;
    label: string;
    definition: string;
    children: { id: string; label: string }[];
}

/** What the visitor chose. The search words stay in the browser: they are not part of the address. */
export interface HelpChoices {
    need: string;
    place: string;
    q: string;
}

export const NO_HELP_CHOICES: HelpChoices = { need: '', place: '', q: '' };

export type HelpGroupKey = 'here' | 'county' | 'region' | 'wide';

export interface HelpGroup {
    key: HelpGroupKey;
    title: string;
    note: string;
    cards: HelpCard[];
}

/** The need and community written in an address (?need=FOOD&place=barstow). Anything that is not a plausible id is dropped. */
export const parseHelpChoices = (search: string): HelpChoices => {
    const params = new URLSearchParams(search);
    const need = params.get('need') ?? '';
    const place = params.get('place') ?? '';

    return {
        need: /^[A-Z]{2,12}(\.[A-Z]{2,12})?$/.test(need) ? need : '',
        place: /^[a-z]+(-[a-z]+)?$/.test(place) ? place : '',
        q: '',
    };
};

export const helpQuery = (choices: HelpChoices): string => {
    const params = new URLSearchParams();
    if (choices.need) params.set('need', choices.need);
    if (choices.place) params.set('place', choices.place);
    const text = params.toString();

    return text ? `?${text}` : '';
};

export const isNarrowed = (choices: HelpChoices): boolean => Object.values(choices).some(Boolean);

/** A group id (FOOD) matches the kinds inside it (FOOD.PANTRY) and itself. */
export const matchesNeed = (card: HelpCard, need: string): boolean =>
    need === '' || card.categories.some((id) => id === need || id.startsWith(`${need}.`));

export const matchesWords = (card: HelpCard, q: string): boolean => {
    const words = q.toLowerCase().split(/\s+/).filter(Boolean);
    const haystack = `${card.name} ${card.description} ${card.type_label}`.toLowerCase();

    return words.every((word) => haystack.includes(word));
};

/** Which group of results a card belongs in for the community chosen (none chosen: any of the listed communities). Null when it serves only another community. */
export const groupOf = (card: HelpCard, place: string, communities: string[]): HelpGroupKey | null => {
    if (card.areas.some((a) => (place ? a === place : communities.includes(a)))) return 'here';
    if (card.areas.includes('county')) return 'county';
    if (card.areas.includes('regional-unspecified')) return 'region';
    if (card.areas.includes('state') || card.areas.includes('national')) return 'wide';

    return null;
};

/** The results in the order a person in need would read them: here, then the county, then help whose area is not stated, then California and national. */
export const groupHelp = (cards: HelpCard[], choices: HelpChoices, places: Record<string, string>): HelpGroup[] => {
    const communities = Object.keys(places);
    const matching = cards.filter((card) => matchesNeed(card, choices.need) && matchesWords(card, choices.q));
    const titles: Record<HelpGroupKey, { title: string; note: string }> = {
        here: { title: choices.place ? `In ${places[choices.place] ?? 'this community'}` : 'In the valley’s towns', note: '' },
        county: { title: 'Across San Bernardino County', note: 'Open to people in any town of the county. Ask about the nearest office or site.' },
        region: {
            title: 'Serving the High Desert, towns not stated',
            note: 'The research did not say which towns these serve. Ask before you travel.',
        },
        wide: { title: 'California and national', note: 'Online and by phone, for anyone who qualifies.' },
    };

    return (['here', 'county', 'region', 'wide'] as HelpGroupKey[]).map((key) => ({
        key,
        ...titles[key],
        cards: matching.filter((card) => groupOf(card, choices.place, communities) === key),
    }));
};

/** How many cards each need (a group or a kind inside it) has, for the community and words chosen. */
export const needCounts = (cards: HelpCard[], choices: HelpChoices, places: Record<string, string>): Map<string, number> => {
    const communities = Object.keys(places);
    const counts = new Map<string, number>();
    cards
        .filter((card) => matchesWords(card, choices.q) && groupOf(card, choices.place, communities) !== null)
        .forEach((card) => {
            const ids = new Set<string>();
            card.categories.forEach((id) => {
                ids.add(id);
                ids.add(id.split('.')[0]);
            });
            ids.forEach((id) => counts.set(id, (counts.get(id) ?? 0) + 1));
        });

    return counts;
};
