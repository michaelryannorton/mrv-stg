// The Outdoors staff screens: the shape of the form and of the list, as the controller sends them
// (App\Support\Outdoors\OutingForm::values and App\Http\Controllers\Outdoors\OutingController).

export type OutingValues = {
    name: string;
    parent_id: string;
    locality: string;
    region: string;
    reach: string;
    kind: string;
    activities: string;
    access: string;
    summary: string;
    research_note: string;
    access_note: string;
    cost_note: string;
    how_to_participate: string;
    access_detail: string;
    location_hint: string;
    map_search: string;
    miles: string;
    distance_basis: string;
    effort: string;
    gain_ft: string;
    sources: { label: string; url: string }[];
    needs_check: boolean;
    checked_on: string;
    internal_notes: string;
    is_hidden: boolean;
};

export interface OutingOptions {
    reach: Record<string, string>;
    access: Record<string, string>;
    regions: string[];
    kinds: string[];
    localities: string[];
}

export interface OutingParent {
    id: number;
    name: string;
    locality: string;
}

export interface OutingRecord {
    id: number;
    name: string;
    slug: string;
    source_id: string;
    parent: { id: number; name: string } | null;
    parts: number;
    onPage: boolean;
    saved: string | null;
}

export interface OutingRow {
    id: number;
    name: string;
    locality: string;
    kind: string;
    reach: string;
    access: string;
    hidden: boolean;
    checked: string;
    attention: string[];
}

export interface OutingListChoices {
    status: string;
    q: string;
    region: string;
    reach: string;
}

/** The address of the list for some choices, leaving out what is not chosen. */
export function listQuery(choices: OutingListChoices, page = 1): Record<string, string> {
    const query: Record<string, string> = {};
    if (choices.status !== 'shown') query.status = choices.status;
    if (choices.q !== '') query.q = choices.q;
    if (choices.region !== '') query.region = choices.region;
    if (choices.reach !== '') query.reach = choices.reach;
    if (page > 1) query.page = String(page);

    return query;
}
