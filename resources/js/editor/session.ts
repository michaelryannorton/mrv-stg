import { createContext, useContext } from 'react';
import { type EditedPage, type PageState } from './types';

/** What the toolbar needs and keeps: the page, its state on the server and what was last saved. */
export const Session = createContext<{
    page: EditedPage;
    state: PageState;
    setState: (state: PageState) => void;
    saved: string;
    setSaved: (saved: string) => void;
} | null>(null);

export function useSession() {
    const session = useContext(Session);
    if (!session) throw new Error('The editor toolbar was drawn outside the editor.');
    return session;
}

/** What a button reported, and the page (as a fingerprint) it was reported about. */
export interface Note {
    text: string;
    about: string;
}

/** The toolbar's status line: a report while the page is unchanged since it, otherwise where the page stands. */
export function statusLine(note: Note | null, now: string, saved: string, otherwise: string): string {
    if (note && note.about === now && note.text) return note.text;
    return now !== saved ? 'Changes not saved' : otherwise;
}

/** The same data with its keys in order: the editor rebuilds blocks with their settings in another order. */
function ordered(value: unknown): unknown {
    if (Array.isArray(value)) return value.map(ordered);
    if (value && typeof value === 'object') {
        return Object.fromEntries(
            Object.entries(value)
                .sort(([a], [b]) => a.localeCompare(b))
                .map(([key, inner]) => [key, ordered(inner)]),
        );
    }
    return value;
}

/** The parts of the editor's data that are saved, as one string, to tell whether anything changed. */
export function fingerprint(data: { root?: { props?: Record<string, unknown> }; content?: unknown[] }): string {
    return JSON.stringify(ordered([data.root?.props?.title ?? '', data.root?.props?.description ?? '', data.content ?? []]));
}
