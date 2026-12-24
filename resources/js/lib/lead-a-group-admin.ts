// The Lead a Group staff screens: the shape of the form and of the list, as the controller sends them
// (App\Support\Leaders\LeaderGuideForm::values and App\Http\Controllers\Leaders\LeaderGuideController).

import { type ReviewChoices, type ReviewRecord, type ReviewRow } from '@/lib/collections';

export type GuideValues = {
    version: string;
    title: string;
    summary: string;
    stage: string;
    position: number;
    tool: string;
    body: string;
    status: string;
    reviewed_on: string;
    internal_notes: string;
};

export interface GuideOptions {
    stages: Record<string, string>;
    tools: Record<string, string>;
    statuses: Record<string, string>;
}

export interface GuideRecord extends ReviewRecord {
    id: number;
    title: string;
    slug: string;
    onPage: boolean;
    saved: string | null;
    reviewed_by: string | null;
}

export interface GuideRow extends ReviewRow {
    id: number;
    title: string;
    stage: string;
    status: string;
    status_key: string;
    hidden: boolean;
    minutes: number;
    reviewed: string;
}

export interface GuideListChoices extends ReviewChoices {
    status: string;
    stage: string;
    q: string;
}

/** The address of the list for some choices, leaving out what is not chosen. */
export function guideListQuery(choices: GuideListChoices): Record<string, string> {
    const query: Record<string, string> = {};
    if (choices.status !== 'draft') query.status = choices.status;
    if (choices.stage !== '') query.stage = choices.stage;
    if (choices.q !== '') query.q = choices.q;

    if (choices.attention !== '') query.attention = choices.attention;
    if (choices.state !== '') query.state = choices.state;
    return query;
}
