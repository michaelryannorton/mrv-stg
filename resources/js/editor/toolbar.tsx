import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Button, createUsePuck, useGetPuck } from '@puckeditor/core';
import { useEffect, useState } from 'react';
import { send } from './api';
import { fingerprint, statusLine, useSession, type Note } from './session';
import { type PageState } from './types';

// Save, preview, publish now or later, history, and going back to the built-in page.

const useEditor = createUsePuck();

export default function Toolbar() {
    const { screen_help: help } = usePage<SharedData>().props;
    const { page, state, setState, saved, setSaved } = useSession();
    const data = useEditor((s) => s.appState.data);
    const getPuck = useGetPuck();
    const [note, setNote] = useState<Note | null>(null);
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    const [at, setAt] = useState('');
    const [confirming, setConfirming] = useState<string | null>(null);
    const now = fingerprint(data);
    const dirty = now !== saved;

    // The browser asks before leaving with changes that are not saved.
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    async function post(name: string, body: unknown): Promise<PageState> {
        const answer = await send<{ state: PageState }>('POST', route(name, page.key), body);
        setState(answer.state);
        return answer.state;
    }

    /** Saves what is on screen and returns the page's new state, with the draft's token. */
    async function save(): Promise<PageState> {
        const current = getPuck().appState.data;
        const root = (current.root.props ?? {}) as { title?: string; description?: string };
        const answer = await send<{ state: PageState }>('PUT', route('content.pages.save', page.key), {
            title: root.title ?? '',
            description: root.description ?? '',
            data: { content: current.content },
            token: state.token,
        });
        setState(answer.state);
        setSaved(fingerprint(current));
        return answer.state;
    }

    async function run(work: () => Promise<string>) {
        setBusy(true);
        setConfirming(null);
        // Taken before the work starts: an edit made while it runs is not covered by what it reports.
        const about = fingerprint(getPuck().appState.data);
        setNote({ text: 'Working…', about });
        try {
            setNote({ text: await work(), about });
        } catch (error) {
            setNote({ text: (error as Error).message, about });
        } finally {
            setBusy(false);
        }
    }

    const saveDraft = () =>
        run(async () => {
            await save();
            return 'Draft saved.';
        });

    const publish = (when?: string) =>
        run(async () => {
            const fresh = await save();
            await post('content.pages.publish', { token: fresh.token, at: when ?? null });
            // A schedule is announced by the status line itself.
            return when ? '' : 'Published.';
        });

    const restore = (version: number) =>
        run(async () => {
            await post('content.pages.restore', { version, token: state.token });
            setSaved(fingerprint(getPuck().appState.data));
            window.location.reload();
            return 'Restoring…';
        });

    /** A second press is needed for the actions that change what visitors see or replace the draft. */
    const confirmed = (key: string, action: () => void) => () => (confirming === key ? action() : setConfirming(key));

    const published = state.live ? `Published ${state.live.at}` : page.made ? 'Not on the site yet' : 'Visitors see the built-in page';
    const status = state.token ? `Draft saved, not published. ${published}` : published;

    return (
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13 }}>
            <a href={route('content.pages.index')} style={{ textDecoration: 'underline' }}>
                All pages
            </a>
            {help && (
                <a href={help} target="_blank" rel="noopener" style={{ textDecoration: 'underline' }}>
                    Help<span className="sr-only"> with this screen (opens in a new tab)</span>
                </a>
            )}
            <span role="status" style={{ maxWidth: 300, lineHeight: 1.3 }}>
                {statusLine(note, now, saved, state.scheduled ? `Scheduled for ${state.scheduled.at}` : status)}
            </span>
            <Button type="button" variant="secondary" onClick={saveDraft} disabled={busy}>
                Save draft
            </Button>
            <Button type="button" variant="secondary" onClick={() => setOpen(!open)} aria-expanded={open}>
                More
            </Button>
            <Button type="button" onClick={confirmed('publish', () => publish())} disabled={busy || !!state.scheduled}>
                {confirming === 'publish' ? 'Press again to publish' : 'Publish'}
            </Button>

            {open ? (
                <div
                    style={{
                        // Fixed to the window: the editor's header cuts off anything that hangs below it.
                        position: 'fixed',
                        top: 62,
                        right: 12,
                        width: 340,
                        maxHeight: '70vh',
                        overflow: 'auto',
                        zIndex: 20,
                        background: '#fff',
                        border: '1px solid #ccc',
                        borderRadius: 8,
                        boxShadow: '0 8px 24px rgba(0,0,0,0.15)',
                        padding: 14,
                        display: 'flex',
                        flexDirection: 'column',
                        gap: 10,
                    }}
                >
                    <span>{status}</span>
                    {state.draftSavedAt ? <span>Draft saved {state.draftSavedAt}</span> : null}
                    <a href={route('content.pages.preview', page.key)} target="_blank" rel="noreferrer" style={{ textDecoration: 'underline' }}>
                        Preview the saved draft in a new tab
                    </a>
                    <a href={page.address} target="_blank" rel="noreferrer" style={{ textDecoration: 'underline' }}>
                        Open the public page
                    </a>

                    <hr />
                    {state.scheduled ? (
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={busy}
                            onClick={() => run(async () => (await post('content.pages.unschedule', {}), 'The schedule was cancelled.'))}
                        >
                            Cancel the scheduled publish
                        </Button>
                    ) : (
                        <label style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
                            Publish later (Pacific time)
                            <input
                                type="datetime-local"
                                value={at}
                                onChange={(event) => setAt(event.target.value)}
                                style={{ padding: 4, border: '1px solid #ccc', borderRadius: 4 }}
                            />
                            <Button type="button" variant="secondary" disabled={busy || !at} onClick={() => publish(at)}>
                                Schedule
                            </Button>
                        </label>
                    )}

                    {state.live || state.scheduled ? (
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={busy}
                            onClick={confirmed('built-in', () =>
                                run(
                                    async () => (
                                        await post('content.pages.built-in', {}),
                                        page.made ? 'The page is offline. Visitors get a "not found" page.' : 'Visitors now see the built-in page.'
                                    ),
                                ),
                            )}
                        >
                            {confirming === 'built-in'
                                ? page.made
                                    ? 'Press again to take it offline'
                                    : 'Press again to go back'
                                : page.made
                                  ? 'Take the page offline'
                                  : 'Go back to the built-in page'}
                        </Button>
                    ) : null}

                    <hr />
                    <strong>Published versions</strong>
                    {state.history.length === 0 ? <span>None yet.</span> : null}
                    {state.history.map((version) => (
                        <div key={version.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                            <span style={{ flex: 1 }}>
                                {version.at}
                                {version.by ? `, ${version.by}` : ''}
                            </span>
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={busy}
                                onClick={confirmed(`restore-${version.id}`, () => restore(version.id))}
                            >
                                {confirming === `restore-${version.id}` ? 'Replace draft?' : 'Restore'}
                            </Button>
                        </div>
                    ))}
                </div>
            ) : null}
        </div>
    );
}
