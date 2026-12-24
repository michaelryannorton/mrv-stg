// The Find Help staff screens: the shape of the form and of the list, as the controller sends them
// (App\Support\FindHelp\HelpForm::values and App\Http\Controllers\FindHelp\HelpResourceController).

import { type ReviewChoices, type ReviewRecord, type ReviewRow } from '@/lib/collections';

export type HelpValues = {
    version: string;
    name: string;
    scope: string;
    type: string;
    description: string;
    intake: string;
    phone: string;
    email: string;
    show_email: boolean;
    address: string;
    show_address: boolean;
    cta_url: string;
    cta_directory: boolean;
    categories: string[];
    areas: string[];
    audience: string;
    hours: string;
    eligibility: string;
    cost: string;
    languages: string;
    organization: string;
    sources: { label: string; url: string }[];
    status: string;
    closed_until: string;
    urgent: boolean;
    priority: string;
    confirmed_on: string;
    confirmed_method: string;
    checked_on: string;
    internal_notes: string;
};

export interface HelpOptions {
    types: Record<string, string>;
    scopes: Record<string, string>;
    statuses: Record<string, string>;
    methods: Record<string, string>;
    priorities: Record<string, string>;
    areas: Record<string, string>;
    needs: { id: string; label: string; definition: string; children: { id: string; label: string }[] }[];
}

export interface HelpRecord extends ReviewRecord {
    id: number;
    name: string;
    slug: string;
    source_id: string;
    onPage: boolean;
    evidence: { source?: string; link?: string; phone?: string; address?: string };
    editorial_note: string | null;
    related: { source_id: string; reason: string; id: number | null; name: string }[];
    saved: string | null;
    confirmed_by: string | null;
}

export interface HelpRow extends ReviewRow {
    id: number;
    name: string;
    source_id: string;
    status: string;
    status_key: string;
    priority: string;
    scope: string;
    needs: string[];
    hidden: boolean;
    confirmed: string;
    attention: string[];
}

export interface HelpListChoices extends ReviewChoices {
    status: string;
    q: string;
    need: string;
    area: string;
}

/** The address of the list for some choices, leaving out what is not chosen. */
export function helpListQuery(choices: HelpListChoices, page = 1): Record<string, string> {
    const query: Record<string, string> = {};
    if (choices.status !== 'queue') query.status = choices.status;
    if (choices.q !== '') query.q = choices.q;
    if (choices.need !== '') query.need = choices.need;
    if (choices.area !== '') query.area = choices.area;
    if (choices.attention !== '') query.attention = choices.attention;
    if (choices.state !== '') query.state = choices.state;
    if (page > 1) query.page = String(page);

    return query;
}

/** A list of ids with one id switched on or off, keeping the order they were chosen in. */
export const toggleId = (ids: string[], id: string, on: boolean): string[] =>
    on ? (ids.includes(id) ? ids : [...ids, id]) : ids.filter((x) => x !== id);
