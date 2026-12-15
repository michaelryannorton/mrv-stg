import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * Takes the reader to the section named in the address, on a page whose sections are drawn by React: the browser cannot
 * find one by itself, and on a full load Inertia scrolls back to the top after the page has mounted, so the jump is made
 * again once its first visit is done. A sticky public header is measured, so that it does not cover the section's title.
 * `onHidden` is called for an address whose section is not on the page at the moment, as when a search is hiding it.
 */
export function useSectionJump(onHidden?: () => void): void {
    const hidden = useRef(onHidden);

    useEffect(() => {
        const show = (behavior: ScrollBehavior) => {
            const id = window.location.hash.slice(1);
            if (!id) return;
            const jump = () => {
                const section = document.getElementById(id);
                if (!section) return;
                // A smooth scroll that is already under way is stopped only by a scroll that moves the page. The reader
                // may be at the section already, with Inertia's scroll to the top still to run: go to the top first.
                if (behavior === 'instant') window.scrollTo({ top: 0, behavior });
                section.scrollIntoView({ behavior });
            };
            if (document.getElementById(id)) jump();
            else {
                hidden.current?.();
                window.setTimeout(jump, 50);
            }
        };
        const measure = () => {
            const header = document.getElementById('site-header');
            if (header) document.documentElement.style.setProperty('--manual-offset', `${header.offsetHeight + 12}px`);
        };
        const onChange = () => show('auto');
        measure();
        window.addEventListener('resize', measure);
        // Arriving from outside jumps there at once: these pages are long, and smooth scrolling would travel all of one.
        show('instant');
        window.addEventListener('hashchange', onChange);
        // The short wait lets Inertia's scroll be asked for, so that this one comes after it.
        let again: number | undefined;
        const stopListening = router.on('navigate', () => {
            stopListening();
            again = window.setTimeout(() => show('instant'), 50);
        });

        return () => {
            stopListening();
            window.clearTimeout(again);
            window.removeEventListener('hashchange', onChange);
            window.removeEventListener('resize', measure);
            document.documentElement.style.removeProperty('--manual-offset');
        };
    }, []);
}
