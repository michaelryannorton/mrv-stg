// The Lead a Group pages: the shape of a guide, and the two checklists a guide can show. The guides come from the
// database through App\Support\Leaders\LeaderGuides; the checklists below are the only content kept here. A checklist's
// ticks are kept in the visitor's own browser (localStorage) and are never sent to the site.
import { type TextNode } from '@/blocks/rich-text';

export interface GuideCard {
    slug: string;
    title: string;
    summary: string;
    stage: string;
    minutes: number;
    tool: ToolId | null;
    /** True until an editor has reviewed the guide. */
    draft: boolean;
}

export interface GuideStage {
    id: string;
    label: string;
    blurb: string;
    guides: GuideCard[];
}

export interface GuideDetail extends GuideCard {
    stage_label: string;
    body: TextNode[];
    reviewed_label: string | null;
    previous: { slug: string; title: string } | null;
    next: { slug: string; title: string } | null;
}

export type ToolId = 'readiness' | 'first-gathering';

export interface ChecklistGroup {
    title: string;
    items: { id: string; text: string }[];
}

export interface Checklist {
    id: ToolId;
    title: string;
    intro: string;
    groups: ChecklistGroup[];
}

export const CHECKLISTS: Record<ToolId, Checklist> = {
    readiness: {
        id: 'readiness',
        title: 'Readiness check',
        intro: 'Tick what is already true. Nothing is scored, and the ticks stay in this browser. A blank box is something to plan for.',
        groups: [
            {
                title: 'The idea',
                items: [
                    { id: 'idea-sentence', text: 'I can say in one sentence what people will do and who it is for.' },
                    { id: 'idea-first', text: 'I have an idea for a first gathering that needs little money or equipment.' },
                    { id: 'idea-nearby', text: 'I have looked at what already meets near me.' },
                ],
            },
            {
                title: 'Time and place',
                items: [
                    { id: 'time-hours', text: 'I can give a few hours before a gathering and the time of the gathering itself.' },
                    { id: 'time-schedule', text: 'I can keep a schedule, even a monthly one, for at least three months.' },
                    { id: 'place-public', text: 'I know a public place I could meet, or I know how to find one.' },
                ],
            },
            {
                title: 'People',
                items: [
                    { id: 'people-welcome', text: 'I am willing to greet people I do not know.' },
                    { id: 'people-ask', text: 'I am willing to ask one person for help with a small job.' },
                    { id: 'people-problem', text: 'I know who I would call if something went wrong, and that 911 is for danger.' },
                ],
            },
        ],
    },
    'first-gathering': {
        id: 'first-gathering',
        title: 'First gathering checklist',
        intro: 'Tick each step as you do it. The ticks stay in this browser on this device. Use Print to take a copy with you.',
        groups: [
            {
                title: 'About two weeks before',
                items: [
                    { id: 'day', text: 'Choose the day, the start time and the end time.' },
                    { id: 'place', text: 'Choose a place and ask the questions in the guide about places.' },
                    { id: 'weather', text: 'Decide what you will do in heat, wind, smoke or rain, and when you will decide.' },
                    {
                        id: 'announce',
                        text: 'Write the announcement: what happens, who it is for, where, when, how long, what to bring, what it costs.',
                    },
                    { id: 'access', text: 'Say how to arrive, whether there are steps, restrooms and seating, and who to ask.' },
                ],
            },
            {
                title: 'The week before',
                items: [
                    { id: 'remind', text: 'Remind the people who said they are coming.' },
                    { id: 'helper', text: 'Ask one person to help you welcome people.' },
                    { id: 'phone', text: 'Write down the place’s phone number, and have your phone charged.' },
                    { id: 'supplies', text: 'Gather supplies, water, a sign and something to write on.' },
                ],
            },
            {
                title: 'At the gathering',
                items: [
                    { id: 'early', text: 'Arrive at least fifteen minutes early.' },
                    { id: 'greet', text: 'Greet each person, ask their name and introduce them to someone.' },
                    { id: 'start', text: 'Start roughly on time, say what will happen and when it ends.' },
                    { id: 'end', text: 'End when you said you would.' },
                ],
            },
            {
                title: 'Afterward',
                items: [
                    { id: 'thank', text: 'Thank people, and say when the next gathering is or how you will decide.' },
                    { id: 'notes', text: 'Write down what went well and what you would change.' },
                    { id: 'stay', text: 'Tell people how to hear about the next one.' },
                ],
            },
        ],
    },
};

/** The key a checklist's ticks are stored under in this browser. */
export const storageKey = (id: ToolId): string => `mrv.lead.${id}`;

/** The ticked ids a browser has stored for a checklist; anything unreadable counts as nothing ticked. */
export function readTicks(id: ToolId, storage: Pick<Storage, 'getItem'> | null): string[] {
    if (!storage) return [];
    try {
        const parsed: unknown = JSON.parse(storage.getItem(storageKey(id)) ?? '[]');
        const known = new Set(CHECKLISTS[id].groups.flatMap((g) => g.items.map((i) => i.id)));
        return Array.isArray(parsed) ? parsed.filter((x): x is string => typeof x === 'string' && known.has(x)) : [];
    } catch {
        return [];
    }
}

/** The ticks after one item is switched; the list keeps no duplicates. */
export function toggled(ticks: string[], id: string): string[] {
    return ticks.includes(id) ? ticks.filter((t) => t !== id) : [...ticks, id];
}

/** How many of a checklist's items are ticked, and how many it has. */
export function progress(id: ToolId, ticks: string[]): { done: number; total: number } {
    const all = CHECKLISTS[id].groups.flatMap((g) => g.items.map((i) => i.id));
    return { done: all.filter((x) => ticks.includes(x)).length, total: all.length };
}
