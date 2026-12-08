import { router } from '@inertiajs/react';
import { useEffect } from 'react';

export const LEAVE_QUESTION = 'You have changes that are not saved. Leave and lose them?';

/**
 * Asks before changes that are not saved are left behind. The browser asks when the document is left; the app's own links
 * change screens inside one document, so those are asked about here. The screens that use this are opened with a full
 * page load, so that the Back button leaves the document too.
 */
export function useUnsavedWarning(unsaved: boolean) {
    useEffect(() => {
        if (!unsaved) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        const stop = router.on('before', (event) => {
            // Sidebar links fetch ahead while the pointer is over them; that leaves nothing.
            if (event.detail.visit.prefetch) return;
            if (!window.confirm(LEAVE_QUESTION)) event.preventDefault();
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            stop();
        };
    }, [unsaved]);
}
