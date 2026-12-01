import type { EditorProps } from '@/editor/editor-screen';
import { lazy, Suspense } from 'react';

// The editor is loaded on demand: Puck's own chunks import the code that imports Puck, so a page file that imports it
// directly gets no entry of its own in the build and cannot be served.

const EditorScreen = lazy(() => import('@/editor/editor-screen'));

export default function PageEditor(props: EditorProps) {
    return (
        <Suspense fallback={<p style={{ padding: 24 }}>Loading the editor…</p>}>
            <EditorScreen {...props} />
        </Suspense>
    );
}
