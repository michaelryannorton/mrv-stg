// The Holiday Lights page: the places read from the organizers' map (App\Support\HolidayLights), the filters and
// the pins. The text was typed by the public, so anything put into a Leaflet tooltip or popup is escaped.

import { miles, type Point } from '@/lib/events-browse';
import { escapeHtml } from '@/lib/mrv/html';
import { type PointMarker } from '@/lib/mrv/leaflet-map';

export interface Season {
    year: number;
    /** The last day of signups as it is printed, such as "Wednesday, December 23". */
    closes: string;
}

const TITLE_ENDING = ' High Desert Holiday Light Tour Map & Events Calendar';

/** The tab title of the Holiday Lights page, which keeps the wording the organizers chose for it. */
export const pageTitle = (season: Season) => `${season.year}${TITLE_ENDING}`;

/** Is this the Holiday Lights page's title, which is shown as written, without the site's name added? */
export const isHolidayTitle = (title: string) => /^\d{4}/.test(title) && title.endsWith(TITLE_ENDING);

export interface LightPlace {
    id: string;
    name: string;
    kind: 'display' | 'event';
    town: string;
    area: string;
    point: Point;
    hours: string;
    about: string;
    notes: string;
    features: string[];
    walkUp: string;
    cost: string;
    tickets: string | null;
    media: string | null;
    address: string;
    venue: string;
    type: string;
    organizer: string;
    setting: string;
    ages: string;
    radio: string;
    links: { url: string; label: string }[];
}

export interface LightChoices {
    kind: '' | 'display' | 'event';
    area: string;
    walkUp: boolean;
    music: boolean;
}

export const ALL_AREAS = 'all';
export const HOME_AREA = 'Victor Valley';

export const KINDS: { value: LightChoices['kind']; label: string }[] = [
    { value: '', label: 'Everything' },
    { value: 'display', label: 'Light displays' },
    { value: 'event', label: 'Holiday events' },
];

export const KIND_COLORS = { display: '#B5532F', event: '#4E7A51' } as const;

export const areasOf = (places: LightPlace[]): string[] =>
    [...new Set(places.map((p) => p.area))].sort((a, b) => (a === HOME_AREA ? -1 : b === HOME_AREA ? 1 : a.localeCompare(b)));

/** The page opens on the Victor Valley when it has any places there. */
export const openingChoices = (places: LightPlace[]): LightChoices => ({
    kind: '',
    area: places.some((p) => p.area === HOME_AREA) ? HOME_AREA : ALL_AREAS,
    walkUp: false,
    music: false,
});

export interface Listed {
    place: LightPlace;
    distance: number | null;
}

/** What the filters leave, nearest first when there is somewhere to measure from, otherwise by town and name. */
export function browseLights(places: LightPlace[], choices: LightChoices, origin: Point | null, radius: number | null): Listed[] {
    return places
        .filter(
            (p) =>
                (!choices.kind || p.kind === choices.kind) &&
                (choices.area === ALL_AREAS || p.area === choices.area) &&
                (!choices.walkUp || p.walkUp.toLowerCase() === 'yes') &&
                (!choices.music || p.features.includes('Music-synced lights')),
        )
        .map((place) => ({ place, distance: origin ? miles(origin, place.point) : null }))
        .filter((item) => radius === null || item.distance === null || item.distance <= radius)
        .sort(
            (a, b) => (a.distance ?? 0) - (b.distance ?? 0) || a.place.town.localeCompare(b.place.town) || a.place.name.localeCompare(b.place.name),
        );
}

/** Opens turn-by-turn directions in the visitor's own map app; nothing is sent until it is tapped. */
export const directionsUrl = ([lat, lon]: Point): string => `https://www.google.com/maps/dir/?api=1&destination=${lat},${lon}`;

export function lightPins(items: Listed[]): PointMarker[] {
    return items.map(({ place }) => ({
        lat: place.point[0],
        lon: place.point[1],
        radius: place.kind === 'event' ? 10 : 8,
        fillColor: KIND_COLORS[place.kind],
        fillOpacity: 0.9,
        tooltip: escapeHtml(place.name),
        popup:
            `<div class="arts-popup"><strong>${escapeHtml(place.name)}</strong>` +
            (place.hours ? `<br>${escapeHtml(place.hours)}` : '') +
            `<br><a href="#light-${escapeHtml(place.id)}">Details</a> · ` +
            `<a href="${escapeHtml(directionsUrl(place.point))}" target="_blank" rel="noopener noreferrer">Directions</a></div>`,
    }));
}

/** "Mon, Dec 7, 2:50 PM", in the valley's own time. */
export const readAt = (iso: string): string =>
    new Intl.DateTimeFormat('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'America/Los_Angeles',
    }).format(new Date(iso));
