// The Art Galleries staff screens: the shape of the form and of the list, as the controller sends them
// (App\Support\Galleries\GalleryForm::values and App\Http\Controllers\Galleries\GalleryController).

export type GalleryValues = {
    name: string;
    city: string;
    area: string;
    type: string;
    parent_id: string;
    venue_type: string;
    location: string;
    hours_note: string;
    visit: string;
    focus: string;
    summary: string;
    phone: string;
    email: string;
    show_contact: boolean;
    elsewhere_kind: string;
    elsewhere_slug: string;
    sources: { label: string; url: string }[];
    needs_check: boolean;
    checked_on: string;
    internal_notes: string;
    is_hidden: boolean;
};

export interface GalleryOptions {
    types: Record<string, string>;
    visit: Record<string, string>;
    areas: string[];
    cities: string[];
}

export interface GalleryParent {
    id: number;
    name: string;
    city: string;
}

export interface GalleryRecord {
    id: number;
    name: string;
    slug: string;
    source_id: string;
    parts: number;
    onPage: boolean;
    editorial_note: string | null;
    verification_note: string | null;
    saved: string | null;
}

export interface GalleryRow {
    id: number;
    name: string;
    city: string;
    area: string;
    type: string;
    hidden: boolean;
    checked: string;
    attention: string[];
}

export interface GalleryListChoices {
    status: string;
    q: string;
    area: string;
}

/** The address of the list for some choices, leaving out what is not chosen. */
export function galleryListQuery(choices: GalleryListChoices, page = 1): Record<string, string> {
    const query: Record<string, string> = {};
    if (choices.status !== 'shown') query.status = choices.status;
    if (choices.q !== '') query.q = choices.q;
    if (choices.area !== '') query.area = choices.area;
    if (page > 1) query.page = String(page);

    return query;
}
