/**
 * Local Arts: public art and its artists. The pages are sent their data (App\Support\ArtDirectory); search, filters,
 * distance and sort run in the browser, so a visitor's ZIP code or location is never sent anywhere.
 * This replaced the port of production's art.js and its twelve invented entries (2026-12-07).
 */
import { miles, type Point } from '@/lib/events-browse';
import { escapeHtml } from './html';
import { type PointMarker } from './leaflet-map';

/** The ZIP code distances are measured from until the visitor chooses (for testing; Michael, 2026-12-07). */
export const DEFAULT_ZIP = '92395';

export interface Picture {
    url: string;
    credit: string;
    link: string;
    license: string;
    approved: boolean;
}

export interface ArtistRef {
    code: string;
    name: string;
}

/** How well the map point is known: written in the research, found from the street address, or only the ZIP code. */
export type Precision = 'recorded' | 'address' | 'approximate' | null;

export interface ArtCard {
    code: string;
    title: string;
    type: string;
    town: string;
    venue: string;
    year: string;
    status: string;
    statusLabel: string;
    point: Point | null;
    precision: Precision;
    route66: boolean;
    credit: string;
    artists: ArtistRef[];
    picture: Picture | null;
    pictureCount: number;
    text: string;
}

export interface Artwork {
    code: string;
    title: string;
    type: string;
    subtype: string;
    town: string;
    venue: string;
    address: string;
    point: Point | null;
    precision: Precision;
    status: string;
    statusLabel: string;
    access: string;
    accessNotes: string;
    setting: string;
    year: string;
    materials: string;
    dimensions: string;
    description: string;
    themes: string[];
    artists: ArtistRef[];
    credit: string;
    program: string;
    commissionedBy: string;
    hostedBy: string;
    fundedBy: string;
    route66: boolean;
    sources: { title: string; url: string }[];
    pictures: Picture[];
}

export interface ArtistCard {
    code: string;
    name: string;
    group: boolean;
    role: string;
    basedIn: string;
    memorial: boolean;
    workCount: number;
    towns: string[];
    hasWebsite: boolean;
    picture: Picture | null;
}

export interface ArtistPage extends ArtistCard {
    website: string;
    links: { label: string; url: string }[];
    bio: string;
    pictures: Picture[];
}

/** A published show on an artist's page. */
export interface Showing {
    id: number;
    title: string;
    venue: string;
    town: string;
    address: string;
    dates: string;
    details: string;
    url: string;
    coming: boolean;
    with: { code: string; name: string }[];
}

export interface TypeMeta {
    label: string;
    color: string;
}

// Fixed order: art type is an identity, not a magnitude.
export const TYPE_META: Record<string, TypeMeta> = {
    Mural: { label: 'Mural', color: '#C1592F' },
    Sculpture: { label: 'Sculpture', color: '#4E7C9B' },
    Installation: { label: 'Installation', color: '#7C8A6E' },
    Memorial: { label: 'Memorial', color: '#7A4B6B' },
    'Sign / marker': { label: 'Sign / marker', color: '#C79A3D' },
    'Painted infrastructure': { label: 'Painted infrastructure', color: '#375A73' },
};

export const typeMeta = (type: string): TypeMeta => TYPE_META[type] || { label: type || 'Other', color: '#55504A' };

export const VIEWS = ['card', 'table', 'map'] as const;
export type ArtView = (typeof VIEWS)[number];
export const VIEW_LABELS: Record<ArtView, string> = { card: 'Cards', table: 'Table', map: 'Map' };

export const SORTS = ['distance', 'title', 'town', 'newest'] as const;
export type ArtSort = (typeof SORTS)[number];
export const SORT_LABELS: Record<ArtSort, string> = { distance: 'Nearest first', title: 'Title', town: 'Town', newest: 'Newest first' };

export interface ArtChoices {
    q: string;
    town: string;
    type: string;
    route66: boolean;
    /** Leave out works that are planned, gone or may be gone. */
    standing: boolean;
    sort: ArtSort;
    view: ArtView;
}

export const NO_ART_CHOICES: ArtChoices = { q: '', town: '', type: '', route66: false, standing: false, sort: 'distance', view: 'card' };

export function parseArtChoices(search: string): ArtChoices {
    const params = new URLSearchParams(search);
    const sort = params.get('sort') as ArtSort;
    const view = params.get('view') as ArtView;

    return {
        q: (params.get('q') ?? '').slice(0, 100),
        town: params.get('town') ?? '',
        type: params.get('type') ?? '',
        route66: params.get('route66') === '1',
        standing: params.get('standing') === '1',
        sort: SORTS.includes(sort) ? sort : 'distance',
        view: VIEWS.includes(view) ? view : 'card',
    };
}

/** Only what differs from the starting state. The ZIP code is never put in the address. */
export function artQuery(choices: ArtChoices): string {
    const params = new URLSearchParams();
    if (choices.view !== 'card') params.set('view', choices.view);
    if (choices.q.trim()) params.set('q', choices.q.trim());
    if (choices.town) params.set('town', choices.town);
    if (choices.type) params.set('type', choices.type);
    if (choices.route66) params.set('route66', '1');
    if (choices.standing) params.set('standing', '1');
    if (choices.sort !== 'distance') params.set('sort', choices.sort);

    const text = params.toString();
    return text ? `?${text}` : '';
}

export interface Placed {
    card: ArtCard;
    miles: number | null;
}

const fold = (text: string): string => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/** Every word typed must appear somewhere in the artwork's text. */
export const matchesWords = (text: string, query: string): boolean => {
    const haystack = fold(text);
    return fold(query)
        .split(/\s+/)
        .filter(Boolean)
        .every((word) => haystack.includes(word));
};

const standing = (card: ArtCard): boolean => card.status === 'current' || card.status === 'unchecked';

/** A work known only to its ZIP code is listed as if this much farther, so it does not head the list. */
const APPROXIMATE_MILES = 5;

const ranked = (placed: Placed): number =>
    placed.miles === null ? Infinity : placed.miles + (placed.card.precision === 'approximate' ? APPROXIMATE_MILES : 0);

export function browseArt(cards: ArtCard[], choices: ArtChoices, origin: Point | null, radius: number | null): Placed[] {
    const found = cards
        .filter(
            (card) =>
                (!choices.town || card.town === choices.town) &&
                (!choices.type || card.type === choices.type) &&
                (!choices.route66 || card.route66) &&
                (!choices.standing || standing(card)) &&
                matchesWords(card.text, choices.q),
        )
        .map((card) => ({ card, miles: origin && card.point ? miles(origin, card.point) : null }))
        .filter((placed) => !radius || !origin || (placed.miles !== null && placed.miles <= radius));

    const byTitle = (a: Placed, b: Placed) => a.card.title.localeCompare(b.card.title);
    const order: Record<ArtSort, (a: Placed, b: Placed) => number> = {
        distance: (a, b) => ranked(a) - ranked(b) || byTitle(a, b),
        title: byTitle,
        town: (a, b) => a.card.town.localeCompare(b.card.town) || byTitle(a, b),
        newest: (a, b) => Number(b.card.year || 0) - Number(a.card.year || 0) || byTitle(a, b),
    };

    return found.sort(order[choices.sort]);
}

/** The values present with their numbers, by name: the town and type choices. */
export function optionsOf(cards: ArtCard[], key: 'town' | 'type'): { value: string; count: number }[] {
    const counts = new Map<string, number>();
    for (const card of cards) counts.set(card[key], (counts.get(card[key]) ?? 0) + 1);

    return [...counts].map(([value, count]) => ({ value, count })).sort((a, b) => a.value.localeCompare(b.value));
}

export const byline = (item: { artists: ArtistRef[]; credit: string }): string => item.artists.map((a) => a.name).join(', ') || item.credit;

export function milesText(value: number | null, precision: Precision): string {
    if (value === null) return '';
    if (precision === 'approximate') return value < APPROXIMATE_MILES ? 'distance not exact' : `about ${Math.round(value)} mi`;

    return `${value < 10 ? value.toFixed(1) : Math.round(value)} mi`;
}

/** One pin for each spot, listing what is there. Works known only to their ZIP code are not pinned. */
export function artPins(cards: ArtCard[], link: (code: string) => string): PointMarker[] {
    const spots = new Map<string, ArtCard[]>();
    for (const card of cards) {
        if (!card.point || card.precision === 'approximate') continue;
        const key = card.point.join(',');
        spots.set(key, [...(spots.get(key) ?? []), card]);
    }

    return [...spots.values()].map((here) => {
        const first = here[0];
        const [lat, lon] = first.point as Point;
        const rows = here.map((card) => `<a href="${escapeHtml(link(card.code))}">${escapeHtml(card.title)}</a>`).join('<br>');

        return {
            lat,
            lon,
            radius: here.length > 1 ? 11 : 8,
            fillColor: typeMeta(first.type).color,
            fillOpacity: 0.85,
            tooltip: escapeHtml(here.length > 1 ? `${here.length} works: ${first.venue || first.town}` : first.title),
            popup: `<div class="arts-popup">${rows}<br><span class="card-note">${escapeHtml(first.venue || first.town)}</span></div>`,
        };
    });
}

export const initials = (name: string): string =>
    name
        .replace(/[^\p{L}\s-]/gu, ' ')
        .split(/\s+/)
        .filter((word) => /^\p{Lu}/u.test(word))
        .slice(0, 2)
        .map((word) => word[0])
        .join('') || name.slice(0, 1).toUpperCase();
