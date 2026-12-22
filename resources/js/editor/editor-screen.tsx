import { Head } from '@inertiajs/react';
import { Puck, type Data } from '@puckeditor/core';
import '@puckeditor/core/puck.css';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { improveEditor } from './accessibility';
import { send } from './api';
import { config } from './config';
import { Library } from './library';
import SectionList from './section-list';
import { fingerprint, Session } from './session';
import Toolbar from './toolbar';
import { type EditedPage, type LibraryPicture, type PageState } from './types';

// The visual editor for one page. Loaded on demand by pages/content/pages/editor.tsx.

export interface EditorProps {
    page: EditedPage;
    content: { title: string; description: string; data: { content: unknown[] } };
    state: PageState;
    pictures: LibraryPicture[];
}

export default function EditorScreen({ page, content, state: initialState, pictures: initialPictures }: EditorProps) {
    const [data] = useState(() => ({
        root: { props: { title: content.title, description: content.description } },
        content: content.data.content,
    }));
    const [state, setState] = useState(initialState);
    const [saved, setSaved] = useState(() => fingerprint(data));
    const [pictures, setPictures] = useState(initialPictures);

    const refresh = useCallback(() => {
        send<{ pictures: LibraryPicture[] }>('GET', route('content.media.list'))
            .then((answer) => setPictures(answer.pictures))
            .catch(() => {});
    }, []);

    // The library draws its zoom list and left-edge entries after this component mounts, and again as they change.
    useEffect(() => {
        improveEditor(document);
        const watch = new MutationObserver(() => improveEditor(document));
        watch.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });

        return () => watch.disconnect();
    }, []);

    const session = useMemo(() => ({ page, state, setState, saved, setSaved }), [page, state, saved]);
    const library = useMemo(() => ({ pictures, refresh }), [pictures, refresh]);

    // The same objects on each draw: a new override function would make Puck start the toolbar again and lose its state.
    const overrides = useMemo(
        () => ({
            headerActions: () => <Toolbar />,
            outline: ({ children }: { children: React.ReactNode }) => (
                <>
                    <SectionList />
                    {children}
                </>
            ),
        }),
        [],
    );

    return (
        <>
            <Head title={`Edit: ${page.name}`} />
            {/* Puck's panels are light only. Without a dark text color here, the app's dark mode makes some labels white on white. */}
            <div style={{ color: '#181818', colorScheme: 'light' }}>
                {/* The editor draws its own heading bar; this names the page for a screen reader's list of headings. */}
                <h1 className="sr-only">Edit page: {page.name}</h1>
                <Session.Provider value={session}>
                    <Library.Provider value={library}>
                        <Puck
                            config={config}
                            data={data as unknown as Data}
                            overrides={overrides}
                            headerTitle={page.name}
                            ui={{ rightSideBarWidth: 420 }}
                        />
                    </Library.Provider>
                </Session.Provider>
            </div>
        </>
    );
}
