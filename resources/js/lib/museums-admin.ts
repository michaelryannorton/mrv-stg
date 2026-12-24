import type { ReviewRecord } from '@/lib/collections';
import { type RightsInfo } from '@/lib/pictures';

// The Museums edit screens: the shape of the form and of a picture row, as the controllers send them
// (App\Support\Listings\ListingForm::values and App\Http\Controllers\Museums\PictureController::row).

export type MuseumValues = {
    name: string;
    community: string;
    category: string;
    topic: string;
    summary: string;
    highlights: string;
    street_address: string;
    operator: string;
    alternate_names: string;
    visit_mode: string;
    hours: string;
    admission_kind: string;
    adult_usd: string;
    admission: { who: string; usd: string; note: string }[];
    phone: string;
    email: string;
    visit_notes: string;
    extras: { label: string; text: string }[];
    sources: { label: string; url: string }[];
    needs_check: boolean;
    checked_on: string;
    latitude: string;
    longitude: string;
    internal_notes: string;
    version: string;
};

export interface MuseumOptions {
    topics: Record<string, string>;
    visitModes: Record<string, string>;
    admissionKinds: Record<string, string>;
    communities: string[];
}

export interface MuseumRecord extends ReviewRecord {
    id: number;
    name: string;
    slug: string;
    coordinateSource: string;
    onMap: boolean;
    research: Record<string, unknown>;
    saved: string | null;
}

export interface PictureKinds {
    venue: string;
    site: string;
    inside: string;
    area: string;
    history: string;
}

export const PICTURE_KINDS: PictureKinds = {
    venue: 'The museum (its building or grounds)',
    site: 'The park or building it shares',
    inside: 'Inside, collections or programs',
    area: 'The area (not the museum itself)',
    history: 'A historic photograph (not the museum itself)',
};

export interface PictureRow {
    id: number;
    url: string;
    kind: keyof PictureKinds;
    caption: string;
    alt: string;
    creator: string;
    provider: string;
    license: string;
    license_url: string;
    source_url: string;
    approved: boolean;
    is_main: boolean;
    rights: RightsInfo;
}

/** What the source of a map point means, in words for an editor. */
export const POINT_SOURCES: Record<string, string> = {
    research: 'from the research (approximate)',
    census: 'looked up from the address (Census)',
    geocodio: 'looked up from the address (Geocodio)',
    staff: 'typed by an editor',
};
